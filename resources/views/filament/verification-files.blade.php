<div class="space-y-4">
    <p class="text-sm text-gray-500">Confira se a pessoa da selfie é a do documento e se o nome bate com o anúncio. Os arquivos são apagados assim que você aprovar ou recusar.</p>
    <div class="grid gap-4 md:grid-cols-2">
        <div>
            <p class="mb-1 text-sm font-medium">Documento</p>
            <a href="{{ $document }}" target="_blank" rel="noopener"><img src="{{ $document }}" alt="Documento" class="w-full rounded-lg border"></a>
        </div>
        <div>
            <p class="mb-1 text-sm font-medium">Selfie com o documento</p>
            <a href="{{ $selfie }}" target="_blank" rel="noopener"><img src="{{ $selfie }}" alt="Selfie" class="w-full rounded-lg border"></a>
        </div>
    </div>
</div>
