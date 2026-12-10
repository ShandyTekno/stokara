@use('App\Support\ReportFormatter')
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { margin: 26px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111827; }
        h1 { margin: 0; font-size: 17px; color: #1e3a8a; }
        .meta { margin: 3px 0 0; }
        .muted { color: #6b7280; }
        table.summary { width: 100%; border-collapse: collapse; margin: 12px 0; }
        table.summary td { border: 1px solid #cbd5e1; background: #f8fafc; padding: 7px 10px; width: 33.33%; vertical-align: middle; text-align: center; }
        .label { color: #64748b; font-size: 8px; text-transform: uppercase; letter-spacing: 0.3px; }
        .value { margin-top: 2px; font-size: 11.5px; font-weight: bold; color: #1e3a8a; }
        table.data { width: 100%; border-collapse: collapse; border: 1px solid #cbd5e1; }
        table.data thead { display: table-header-group; }
        table.data th { background: #1e3a8a; color: #ffffff; text-align: center; vertical-align: middle; padding: 7px 6px; font-size: 8.5px; font-weight: bold; border: 1px solid #1e3a8a; }
        table.data td { border: 1px solid #e2e8f0; padding: 6px 6px; text-align: center; vertical-align: middle; }
        table.data tbody tr:nth-child(even) td { background: #f8fafc; }
        table.data tr { page-break-inside: avoid; }
        .aman { color: #15803d; font-weight: bold; }
        .menipis { color: #a16207; font-weight: bold; }
        .habis { color: #b91c1c; font-weight: bold; }
        .note { margin: 5px 0 0; color: #64748b; font-size: 8px; }
    </style>
</head>
<body>
    <h1>{{ $report['title'] }}</h1>
    <p class="meta"><strong>{{ $storeName }}</strong></p>
    @foreach ($report['filters_text'] as $line)
        <p class="meta muted">{{ $line }}</p>
    @endforeach
    <p class="meta muted">Dibuat: {{ $generatedAt }}</p>

    <table class="summary">
        @foreach (array_chunk($report['summary'], 3) as $chunk)
            <tr>
                @foreach ($chunk as $item)
                    <td>
                        <div class="label">{{ $item['label'] }}</div>
                        <div class="value">{{ ReportFormatter::display($item['value'], $item['type']) }}</div>
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <table class="data">
        <thead>
            <tr>
                @foreach ($report['columns'] as $col)
                    <th>{{ $col['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($report['rows'] as $row)
                <tr>
                    @foreach ($report['columns'] as $col)
                        @php($value = $row[$col['key']] ?? null)
                        <td class="{{ $col['type'] === 'status' ? $value : '' }}">
                            {{ ReportFormatter::display($value, $col['type']) }}
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($report['columns']) }}" class="muted" style="text-align: center; padding: 14px;">
                        Tidak ada data pada filter ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @foreach ($report['notes'] as $note)
        <p class="note">* {{ $note }}</p>
    @endforeach
</body>
</html>
