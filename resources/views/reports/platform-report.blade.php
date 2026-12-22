<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        body { color: #172033; font-family: {!! $print ? "'Noto Sans Bengali', 'Nirmala UI', Vrinda, sans-serif" : 'DejaVu Sans, sans-serif' !!}; font-size: 10px; }
        h1 { color: #123b62; font-size: 18px; margin-bottom: 4px; }
        .muted { color: #64748b; }
        table { border-collapse: collapse; margin-top: 12px; width: 100%; }
        th, td { border: 1px solid #dbe3ec; padding: 5px; text-align: left; word-break: break-word; }
        th { background: #eef4f8; }
        thead { display: table-header-group; }
        @page { size: A4 landscape; margin: 12mm; }
    </style>
</head>
<body @if ($print) onload="window.print()" @endif>
    <h1>{{ config('app.name') }}: {{ $title }}</h1>
    <p class="muted">{{ $period }} · Made on {{ now()->format('d M Y H:i') }}</p>
    @if ($isCut)
        <p>Only the first {{ count($rows) }} rows are shown here. The CSV file has all of them.</p>
    @endif
    <table>
        <thead><tr>@foreach ($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($headings) }}">Nothing was recorded in this time.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
