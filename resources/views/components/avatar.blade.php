@props(['user', 'size' => 'size-10'])
<span {{ $attributes->merge(['class' => "grid $size shrink-0 place-items-center rounded-full bg-brand-light text-xs font-semibold text-brand-dark"]) }} aria-hidden="true">{{ $user->initials() }}</span>
