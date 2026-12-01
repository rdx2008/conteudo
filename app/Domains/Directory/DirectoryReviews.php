<?php

namespace App\Domains\Directory;

use App\Domains\Platform\Audit;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DirectoryListing;
use App\Models\DirectoryReview;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Avaliações do diretório. Para não haver avaliação inventada, só avalia
 * quem tem o link de um atendimento concluído (o token da reserva), uma
 * vez por atendimento, e a agência aprova antes de publicar.
 */
final class DirectoryReviews
{
    /**
     * Atendimento que ainda pode ser avaliado neste anúncio, ou null.
     */
    public function reviewableBooking(DirectoryListing $listing, string $token): ?Booking
    {
        $booking = Booking::query()->withoutGlobalScope(TenantScope::class)
            ->where('manage_token', $token)
            ->where('tenant_id', $listing->tenant_id)
            ->first();

        if ($booking === null || $booking->status !== BookingStatus::Completed) {
            return null;
        }

        if ($booking->starts_at->lt(CarbonImmutable::now()->subDays(DirectoryReview::WINDOW_DAYS))) {
            return null;
        }

        $already = DirectoryReview::query()->withoutGlobalScope(TenantScope::class)->where('booking_id', $booking->id)->exists();

        return $already ? null : $booking;
    }

    public function submit(DirectoryListing $listing, Booking $booking, int $rating, ?string $comment): DirectoryReview
    {
        if ($rating < 1 || $rating > 5) {
            throw ValidationException::withMessages(['rating' => 'Escolha de 1 a 5 estrelas.']);
        }

        $customer = Customer::query()->withoutGlobalScope(TenantScope::class)->find($booking->customer_id);

        $review = new DirectoryReview([
            'directory_listing_id' => $listing->id,
            'booking_id' => $booking->id,
            'customer_id' => $customer?->id,
            'author_name' => $this->publicName($customer?->name),
            'rating' => $rating,
            'comment' => $comment !== null && trim($comment) !== '' ? Str::limit(trim($comment), 1000, '') : null,
        ]);
        $review->tenant_id = $listing->tenant_id;
        $review->save();

        return $review;
    }

    public function approve(DirectoryReview $review): void
    {
        $review->forceFill(['status' => DirectoryReview::APPROVED, 'moderated_at' => now()])->save();
        $this->recompute($review->directory_listing_id);
        app(Audit::class)->record('review.approved', $review->listing, after: ['avaliacao' => $review->id, 'nota' => $review->rating]);
    }

    public function reject(DirectoryReview $review): void
    {
        $review->forceFill(['status' => DirectoryReview::REJECTED, 'moderated_at' => now()])->save();
        $this->recompute($review->directory_listing_id);
        app(Audit::class)->record('review.rejected', $review->listing, after: ['avaliacao' => $review->id]);
    }

    /** Média e total no anúncio, para ordenar e mostrar sem somar a cada visita. */
    public function recompute(int $listingId): void
    {
        $approved = DirectoryReview::query()->withoutGlobalScope(TenantScope::class)
            ->where('directory_listing_id', $listingId)
            ->where('status', DirectoryReview::APPROVED);

        $count = (clone $approved)->count();
        $avg = $count > 0 ? (float) (clone $approved)->avg('rating') : 0.0;

        DirectoryListing::query()->withoutGlobalScope(TenantScope::class)
            ->whereKey($listingId)
            ->update(['rating_count' => $count, 'rating_avg' => round($avg, 2)]);
    }

    /** "Carla Mendes" vira "Carla M." para não expor o nome completo. */
    private function publicName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $first = $parts[0] ?? '';

        if ($first === '') {
            return 'Cliente';
        }

        $last = count($parts) > 1 ? ' '.mb_strtoupper(mb_substr((string) end($parts), 0, 1)).'.' : '';

        return Str::limit(Str::title($first), 40, '').$last;
    }
}
