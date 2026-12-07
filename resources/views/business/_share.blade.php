{{-- A business page or booking page passed on; a visitor's tap on the WhatsApp button is counted for the business's insights. --}}
@include('partials.share', ['track' => route('business.track', [$team, 'share'])])
