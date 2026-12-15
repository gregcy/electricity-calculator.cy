@props(['for'])
@error($for)
    <p id="{{ $for }}-error" {{ $attributes->merge(['class' => 'mt-1 text-sm font-medium text-red-700 dark:text-red-300']) }}>{{ $message }}</p>
@enderror
