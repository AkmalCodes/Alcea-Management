{{--
    (i) button with a short explanation: shown on hover or keyboard focus on a computer, on tap on a phone (app.js).
    Use for notes that help but are not needed every time: <x-info label="About station">That station's manager verifies its requests.</x-info>
--}}
@props(['label' => 'More information'])
@php $tipId = 'tip-'.substr(md5($label.$slot), 0, 8); @endphp
<span {{ $attributes->merge(['class' => 'info-tip']) }}>
    <button type="button" class="info-tip-btn" aria-label="{{ $label }}" aria-expanded="false" aria-describedby="{{ $tipId }}">
        <svg width="15" height="15" viewBox="0 0 16 16" aria-hidden="true"><circle cx="8" cy="8" r="7.25" fill="currentColor"/><path d="M8.93 6.59 7.13 6.82l-.07.33.35.07c.23.05.28.13.23.36l-.58 2.71c-.15.7.08 1.03.64 1.03.43 0 .93-.2 1.16-.47l.08-.4c-.17.14-.4.2-.56.2-.22 0-.3-.15-.24-.43zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0" fill="var(--alcea-card)"/></svg>
    </button>
    <span class="info-tip-bubble" role="tooltip" id="{{ $tipId }}">{{ $slot }}</span>
</span>
