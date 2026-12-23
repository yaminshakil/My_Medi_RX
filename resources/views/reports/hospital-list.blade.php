<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }} · {{ $hospital }}</title>
    @if ($print)
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;600&display=swap">
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
    <style>
        body { color: #172033; font-family: {!! $print ? "'Noto Sans Bengali', 'Nirmala UI', sans-serif" : 'DejaVu Sans, sans-serif' !!}; font-size: 9px; }
        h1 { color: #123b62; margin-bottom: 2px; }
        .muted { color: #64748b; }
        table { border-collapse: collapse; margin-top: 12px; width: 100%; }
        th, td { border: 1px solid #dbe3ec; padding: 4px 5px; text-align: left; }
        th { background: #eef4f8; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div>{{ $hospital }}</div>
    <div class="muted">{{ $period }} · {{ $total }} {{ $total === 1 ? 'row' : 'rows' }} · Made {{ now()->format('d M Y H:i') }}</div>
    @if ($total > $rows->count())
        <p>Only the first {{ $rows->count() }} rows are shown here. The CSV file has all of them.</p>
    @endif
    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $value)
                        <td>{{ $value ?? '—' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="muted">Nothing to show for these dates.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
