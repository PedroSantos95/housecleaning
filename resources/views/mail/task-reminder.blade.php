{{-- Names come from people, so they stay inside HTML blocks. Markdown does not
     read those, and a name cannot turn into a link. A blank line would end
     the block. --}}
<x-mail::message>
<h1>{{ __('reminder.greeting', ['name' => $name]) }}</h1>
<p>{{ __('reminder.intro', ['household' => $householdName]) }}</p>
@foreach ($groups as $title => $tasks)
<h2>{{ $title }}</h2>
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin-bottom: 24px;">
@foreach ($tasks as $task)
<tr>
<td style="padding: 8px 12px 8px 0; border-bottom: 1px solid #e4e4e7; word-break: break-word;"><strong>{{ $task['name'] }}</strong>@if ($task['since'] !== null)<br><small>{{ $task['since'] }}</small>@endif</td>
<td align="right" style="padding: 8px 0; border-bottom: 1px solid #e4e4e7; white-space: nowrap;">{{ $task['points'] }}</td>
</tr>
@endforeach
</table>
@endforeach

<x-mail::button :url="$todayUrl">{{ __('reminder.open_today') }}</x-mail::button>

<x-slot:subcopy>
<p>{{ __('reminder.reason') }} <a href="{{ $turnOffUrl }}">{{ __('reminder.turn_off') }}</a></p>
</x-slot:subcopy>
</x-mail::message>
