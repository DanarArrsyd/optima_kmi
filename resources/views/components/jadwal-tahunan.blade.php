<form method="GET" action="{{ route('maintenance.control-stroke-dies.schedule-tahunan-pdf') }}" target="_blank" style="display:contents">
    <button type="submit" class="erp-tb-btn" style="border-right:none">
        <i class="bi bi-calendar3"></i>Schedule Tahunan
    </button>
    <select name="customer" class="erp-tb-btn" style="border-right:none" aria-label="Customer jadwal tahunan" required>
        @foreach($customers as $c)
        <option value="{{ $c }}">{{ $c }}</option>
        @endforeach
    </select>
    <select name="tahun" class="erp-tb-btn" aria-label="Tahun jadwal tahunan">
        @foreach($tahunTersedia as $t)
        <option value="{{ $t }}" @selected($t === $tahunIni)>{{ $t }}</option>
        @endforeach
    </select>
</form>
