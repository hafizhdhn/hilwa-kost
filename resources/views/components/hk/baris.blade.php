@props(['label', 'nilai' => null])
<div class="flex items-baseline justify-between gap-4"><dt class="text-gray-500">{{ $label }}</dt><dd class="text-right font-semibold text-gray-950">{{ $nilai ?? $slot }}</dd></div>
