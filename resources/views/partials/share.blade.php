{{-- Passing a page on: a WhatsApp message that already holds the link, and a button that copies it.
     $url is the page to pass on, $say the words that go before it, $id keeps the copied link unique on the page,
     $track (optional) is where a tap on the WhatsApp button is counted.
     The link is on the page as text, so it can still be selected where the copy button cannot run. --}}
@php
    $id ??= 'share-link';
    $track ??= null;
@endphp
<div class="ix-share" data-copy-link>
    <div class="ix-reach">
        <a class="ix-btn" href="https://wa.me/?text={{ rawurlencode($say.' '.$url) }}" target="_blank" rel="noopener" @if ($track) data-track="{{ $track }}" @endif>
            <span class="material-symbols-rounded" aria-hidden="true">send</span>Send on WhatsApp
        </a>
        <button class="ix-btn" type="button" data-copy-from="{{ $id }}" hidden>
            <span class="material-symbols-rounded" aria-hidden="true">content_copy</span><span data-copy-label>Copy link</span>
        </button>
    </div>
    <code class="ix-share__link" id="{{ $id }}">{{ $url }}</code>
</div>
