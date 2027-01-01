<form method="GET" action="{{ route("maintenance.control-stroke-{$jenis}.schedule-pdf") }}" target="_blank" style="display:contents">
    <button type="submit" class="erp-tb-btn" style="border-right:none">
        <i class="bi bi-file-earmark-pdf"></i>Schedule PDF
    </button>
    <select name="bulan" class="erp-tb-btn" aria-label="Bulan jadwal yang dicetak">
        @foreach($bulanTersedia as $b)
        <option value="{{ $b->format('Y-m') }}" @selected($b->format('Y-m') === now()->timezone('Asia/Jakarta')->format('Y-m'))>{{ $b->locale('id')->translatedFormat('M Y') }}</option>
        @endforeach
    </select>
</form>
