{{-- Grouped bars. $labels: x labels. $series: [['name'=>, 'color'=>, 'values'=>[numbers]], ...]. Plain SVG, no library. --}}
@php
    $max = max(0, ...array_map(fn ($s) => max($s['values'] ?: [0]), $series));
    if ($max <= 0) { $max = 1000; } // an empty chart still gets a sensible scale
    $mag = 10 ** floor(log10($max));
    $top = collect([1, 2, 5, 10])->map(fn ($m) => $m * $mag)->first(fn ($v) => $v >= $max);
    $W = 960; $H = 260; $L = 46; $B = 26; $T = 8; $plotH = $H - $B - $T; $plotW = $W - $L - 6;
    $n = count($labels); $group = $plotW / max(1, $n); $bar = min(36, ($group - 14) / max(1, count($series)));
    $short = fn ($v) => $v >= 1000000 ? round($v / 1000000, 1).'M' : ($v >= 1000 ? round($v / 1000, 1).'k' : (string) round($v));
@endphp
<div class="legend">@foreach ($series as $s)<span><i style="background:{{ $s['color'] }}"></i>{{ $s['name'] }}</span>@endforeach</div>
<div class="chart-wrap"><svg class="chart" viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="{{ collect($series)->pluck('name')->implode(' and ') }} by month">
    @foreach ([0, .2, .4, .6, .8, 1] as $f)
        @php $y = $T + $plotH * (1 - $f); @endphp
        <line x1="{{ $L }}" x2="{{ $W - 6 }}" y1="{{ $y }}" y2="{{ $y }}" stroke="#e6e9f0"/>
        <text x="{{ $L - 6 }}" y="{{ $y + 4 }}" text-anchor="end">{{ $short($top * $f) }}</text>
    @endforeach
    @foreach ($labels as $i => $label)
        @php $x0 = $L + $group * $i + ($group - $bar * count($series)) / 2; @endphp
        @foreach ($series as $j => $s)
            @php $h = $plotH * min(1, $s['values'][$i] / $top); @endphp
            <rect x="{{ $x0 + $bar * $j }}" y="{{ $T + $plotH - $h }}" width="{{ $bar - 3 }}" height="{{ max($h, $s['values'][$i] > 0 ? 1 : 0) }}" rx="3" fill="{{ $s['color'] }}"><title>{{ $s['name'] }}, {{ $label }}: {{ number_format($s['values'][$i], 2) }}</title></rect>
        @endforeach
        <text x="{{ $L + $group * ($i + .5) }}" y="{{ $H - 8 }}" text-anchor="middle">{{ $label }}</text>
    @endforeach
</svg></div>
