{{-- One possible sale in the list. $e, $team. --}}
@php($P = \App\Services\Enquiries\SalesPipeline::class)
@include('inbox._row', [
    'href' => route('business.inbox.show', [$team, $e]),
    'subject' => $e->subject,
    'who' => $e->fromLabel().($e->customerTeam ? ' ('.$e->customerTeam->name.')' : ''),
    'meta' => array_values(array_filter([
        $e->sale_value !== null ? $P::rand($e->sale_value) : 'no value yet',
        $e->sale_month && in_array($e->sale_stage, \App\Models\Enquiry::SALE_OPEN, true) ? 'expected '.$e->sale_month->format('F Y') : null,
        $e->sale_lost_reason ? mb_strtolower(\App\Models\Enquiry::SALE_LOST_REASONS[$e->sale_lost_reason]) : null,
        $e->isByHand() ? 'added by hand' : null,
        $e->assignee ? 'with '.$e->assignee->name : null,
        $e->follow_up_on ? 'follow up '.$e->follow_up_on->format('j M') : null,
    ])),
    'plate' => null,
    'initial' => $e->fromLabel(),
    'unread' => false,
    'unreadLabel' => '',
    // The heading above the rows already names the stage.
    'status' => null,
    'statusTone' => null,
    'preview' => null,
    'previewMine' => false,
    'updated' => $e->updated_at,
    'of' => $e,
])
