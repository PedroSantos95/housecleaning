{{-- Plain text, so nothing is escaped. --}}
{!! __('reminder.greeting', ['name' => $name]) !!}

{!! __('reminder.intro', ['household' => $householdName]) !!}

@foreach ($groups as $title => $tasks)
{!! $title !!}
@foreach ($tasks as $task)
- {!! $task['name'] !!} · {!! $task['points'] !!}{!! $task['since'] === null ? '' : ' · '.$task['since'] !!}
@endforeach

@endforeach
{!! __('reminder.open_today') !!}: {!! $todayUrl !!}

{!! __('reminder.reason') !!}
{!! __('reminder.turn_off') !!}: {!! $turnOffUrl !!}
