<?php

use Livewire\Component;

new class extends Component {
    //
};
?>

<div class="px-4 py-10 sm:px-6 lg:px-8">
    <header>
        <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
            Settings
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-300">
            Every configuration the records and the plotter are filed under, in one place.
        </p>
    </header>

    <div class="mt-8 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs dark:border-gray-800 dark:bg-gray-900">
        @php
            $sections = [
                [
                    'route' => 'admin.record-types.index',
                    'label' => 'Record types',
                    'description' => 'Record types are the categories a record can be filed under.',
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.569 3z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M6 6h.008v.008H6V6z" />',
                ],
                [
                    'route' => 'admin.owner-types.index',
                    'label' => 'Owner types',
                    'description' => 'Owner types group the records of a single kind of owner.',
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />',
                ],
                [
                    'route' => 'admin.locations.index',
                    'label' => 'Locations',
                    'description' => 'Locations are the places a record can be filed at.',
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />',
                ],
                [
                    'route' => 'admin.stations.index',
                    'label' => 'Stations',
                    'description' => 'Stations are the DAR offices that handle records.',
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8.288 15.038a5.25 5.25 0 017.424 0M5.106 11.856c3.807-3.808 9.98-3.808 13.788 0M1.924 8.674c5.565-5.565 14.587-5.565 20.152 0M12.53 18.22l-.53.53-.53-.53a.75.75 0 011.06 0z" />',
                ],
                [
                    'route' => 'admin.staff.index',
                    'label' => 'Staff',
                    'description' => 'The personnel of this office, and who signs LTC Form No. 2.',
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0zm1.294 6.336a6.721 6.721 0 01-3.17.789 6.721 6.721 0 01-3.168-.789 3.376 3.376 0 016.338 0z" />',
                ],
                [
                    'route' => 'admin.import.index',
                    'label' => 'Import',
                    'description' => 'Load a backup .sql file into this database.',
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 7.5 7.5 12M12 7.5V21" />',
                ],
            ];
        @endphp

        @foreach ($sections as $section)
            <a
                href="{{ route($section['route']) }}"
                wire:navigate
                @class([
                    'group flex items-center gap-4 px-4 py-3.5 transition hover:bg-gray-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 dark:hover:bg-white/5',
                    'border-b border-gray-200 dark:border-gray-800' => ! $loop->last,
                ])
            >
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
                    <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        {!! $section['icon'] !!}
                    </svg>
                </span>

                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium text-gray-900 dark:text-white">
                        {{ $section['label'] }}
                    </span>
                    <span class="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">
                        {{ $section['description'] }}
                    </span>
                </span>

                <svg class="size-4 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-gray-600 dark:text-gray-500 dark:group-hover:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
                </svg>
            </a>
        @endforeach
    </div>
</div>
