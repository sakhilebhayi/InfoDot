InfoDot numbers for {{ $report['from']->format('l j M') }} to {{ $report['to']->format('l j M Y') }} (South African time)

{{ str_pad('', 28) }}{{ str_pad('Last week', 11, ' ', STR_PAD_LEFT) }}{{ str_pad('Week before', 13, ' ', STR_PAD_LEFT) }}{{ str_pad('In all', 9, ' ', STR_PAD_LEFT) }}
@foreach ($report['rows'] as $row)
{{ str_pad($row['label'], 28) }}{{ str_pad(number_format($row['week']), 11, ' ', STR_PAD_LEFT) }}{{ str_pad(number_format($row['before']), 13, ' ', STR_PAD_LEFT) }}{{ str_pad(number_format($row['total']), 9, ' ', STR_PAD_LEFT) }}
@endforeach

People who came back:
@foreach ($report['retention'] as $window)
  {{ $window['days'] }} {{ $window['days'] === 1 ? 'day' : 'days' }} or more after sign-up: {{ $window['returned'] }} of {{ $window['cohort'] }}@if ($window['share'] !== null) ({{ $window['share'] }}%)@endif

@endforeach

Members only: the official InfoDot account and its own businesses are not counted, except in bookings. The same numbers are in the Growth Centre: {{ route('admin.growth') }}
