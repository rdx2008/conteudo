@if (session('success'))
    <div class="mt-6 rounded-xl border border-success/40 bg-success/10 px-4 py-3 text-sm" role="status">{{ session('success') }}</div>
@endif

@if ($errors->any())
    <div class="mt-6 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm" role="alert">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif
