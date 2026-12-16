@props(['price' => null])
@if ($price)
<p class="text-white text-lg font-semibold w-full pt-4">
    {{ __('Current price (:month, tariff 01): :full per kWh, :credit per kWh covered by solar credits', ['month' => $price['periodLabel'], 'full' => $price['full'], 'credit' => $price['withCredits']]) }}
</p>
@endif
