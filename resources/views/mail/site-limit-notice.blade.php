@if ($deadline)
Your account has more active websites than your plan includes.

All of them stay online until {!! $deadline->format('F j, Y') !!}. Before then, choose which one to keep, or get Plus again:

{!! route('billing.edit') !!}

If you do nothing, "{!! $keptSiteName !!}" stays online and the others are archived. Archived websites are offline, but nothing is deleted.
@else
The time to choose has passed, so "{!! $keptSiteName !!}" stays online and your other websites are archived.

Nothing was deleted. You can switch which website is online, or get Plus to restore the others:

{!! route('dashboard') !!}
@endif
