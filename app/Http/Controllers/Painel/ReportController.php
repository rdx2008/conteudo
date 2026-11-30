<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Reports\Reports;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Relatórios da profissional (escopo T16) e exportação em CSV.
 */
final class ReportController extends Controller
{
    public function __construct(
        private readonly Reports $reports,
        private readonly CurrentTenant $current,
    ) {}

    public function index(Request $request): Response
    {
        $tenant = $this->current->getOrFail();
        $period = $this->reports->period($tenant->timezone, $request->query('dias'), $request->query('de'), $request->query('ate'));

        return Inertia::render('Painel/Reports/Index', [
            'period' => [
                'from' => $period['from']->toDateString(),
                'to' => $period['to']->toDateString(),
                'preset' => $period['preset'],
                'label' => $period['from']->format('d/m/Y').' a '.$period['to']->format('d/m/Y'),
            ],
            'presets' => Reports::PRESETS,
            'report' => $this->reports->build($tenant, $period['from'], $period['to']),
        ]);
    }

    public function customersCsv(): StreamedResponse
    {
        $tenant = $this->current->getOrFail();
        $rows = $this->reports->customerRows($tenant);

        return $this->csv('clientes-'.$tenant->slug.'.csv', [
            'Nome', 'E-mail', 'WhatsApp', 'Cadastro', 'Atendimentos concluídos', 'Total pago (R$)', 'Último atendimento', 'Aviso por WhatsApp', 'Bloqueada',
        ], array_map(fn (array $r): array => [
            $r['name'], $r['email'], $r['phone'], $r['created'], $r['visits'], $this->money((int) $r['spent_cents']), $r['last_visit'], $r['whatsapp'], $r['blocked'],
        ], $rows));
    }

    public function revenueCsv(Request $request): StreamedResponse
    {
        $tenant = $this->current->getOrFail();
        $period = $this->reports->period($tenant->timezone, $request->query('dias'), $request->query('de'), $request->query('ate'));
        $rows = $this->reports->revenueRows($tenant, $period['from'], $period['to']);

        return $this->csv(sprintf('faturamento-%s-%s-a-%s.csv', $tenant->slug, $period['from']->toDateString(), $period['to']->toDateString()), [
            'Data', 'Tipo', 'Descrição', 'Cliente', 'Valor (R$)',
        ], array_map(fn (array $r): array => [
            $r['date'], $r['type'], $r['description'], $r['customer'], $this->money($r['amount_cents']),
        ], $rows));
    }

    /**
     * CSV no padrão do Excel brasileiro: ponto e vírgula e BOM UTF-8.
     *
     * @param  list<string>  $header
     * @param  array<int, array<int, string|int>>  $rows
     */
    private function csv(string $filename, array $header, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{FEFF}");
            fputcsv($out, $header, ';', '"', '');

            foreach ($rows as $row) {
                // Evita fórmula no Excel (injeção de CSV).
                fputcsv($out, array_map(fn (string|int $v): string|int => is_string($v) && preg_match('/^[=+\-@]/', $v) === 1 ? "'".$v : $v, $row), ';', '"', '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '');
    }
}
