@props([
    'label',
    'name',
    'items',
    'addMethod',
    'removeMethod',
    'addLabel',
    'placeholder' => 'Full name',
    'required' => false,
    'multiple' => true,
    'hint' => null,
])

{{--
    A repeatable list of party names.

    One transfer can have several owners on a side -- co-owners, heirs, spouses
    -- so both the new-application form and LTC Form No. 1 collect a list rather
    than a single name. The list is bound to a Livewire array (`transferors`,
    `transferees`); the row ids are built from the array key so each input keeps
    its label as rows are added and removed.
--}}
@php($removable = $multiple && count($items) > 1)

<fieldset>
    <legend class="block text-sm font-medium text-gray-700 dark:text-gray-300">
        {{ $label }}
        @if ($required)
            <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
            <span class="sr-only">(required)</span>
        @endif
    </legend>

    @if ($hint)
        <p id="{{ $name }}-hint" class="mt-1 text-xs text-gray-500 dark:text-gray-300">{{ $hint }}</p>
    @endif

    <div class="mt-1 space-y-2">
        @foreach ($items as $index => $item)
            <div class="flex items-center gap-2" wire:key="{{ $name }}-{{ $index }}">
                <label for="{{ $name }}.{{ $index }}" class="sr-only">{{ $label }} {{ $index + 1 }}</label>

                <div class="min-w-0 flex-1">
                    <x-form.input :name="$name.'.'.$index" autocomplete="off" :placeholder="$placeholder" />
                </div>

                @if ($removable)
                    <button
                        type="button"
                        wire:click="{{ $removeMethod }}({{ $index }})"
                        class="shrink-0 rounded-md p-2 text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:text-gray-500 dark:hover:bg-white/5 dark:hover:text-white"
                    >
                        <span class="sr-only">Remove {{ Str::lower($label) }} {{ $index + 1 }}</span>

                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                @endif
            </div>
        @endforeach
    </div>

    @if ($multiple)
        <button
            type="button"
            wire:click="{{ $addMethod }}"
            class="mt-2 text-sm font-medium text-brand-600 hover:text-brand-500 hover:underline dark:text-brand-300"
        >
            {{ $addLabel }}
        </button>
    @endif

    @error($name)
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror

    @foreach ($items as $index => $item)
        @error($name.'.'.$index)
            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    @endforeach
</fieldset>
