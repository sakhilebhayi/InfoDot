{{-- A gig's state as a phrase in a chip (DESIGN.md: states are phrases, never stencil stamps). --}}
<span @class(['ix-chip', 'ix-chip--open' => in_array($gig->status, ['open', 'in_progress'], true), 'ix-chip--done' => $gig->status === 'completed', 'ix-chip--info' => in_array($gig->status, ['awaiting_payment', 'delivered', 'disputed'], true)])>{{ $gig->statusWords() }}</span>
