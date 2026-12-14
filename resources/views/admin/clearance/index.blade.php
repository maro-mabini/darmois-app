<?php

use App\Enums\ClearanceRequirement;
use App\Enums\ClearanceRequirementStatus;
use App\Enums\ClearanceStage;
use App\Enums\ClearanceStatement;
use App\Models\ClearanceApplication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    /**
     * The oldest year offered by the filed-on date picker.
     */
    private const EARLIEST_YEAR = 1850;

    /**
     * Who is transferring. A transfer can name several owners, so this is a
     * list; the modal starts with one blank row.
     *
     * @var array<int, string>
     */
    public array $transferors = [''];

    /**
     * Who is receiving. Read the same way as the transferors.
     *
     * @var array<int, string>
     */
    public array $transferees = [''];

    /**
     * The instrument the transfer is carried out with, as its enum value. It
     * decides whether the transferors have to be named at all, and how many
     * transferees the instrument can have.
     */
    public string $instrument = '';

    public string $title_number = '';

    public string $tax_declaration_number = '';

    public string $survey_number = '';

    public string $lot_number = '';

    /**
     * Where the parcel sits, as the certification's "located at" line reads it.
     */
    public string $location = '';

    /**
     * The parcel size in hectares, kept as the string the input holds so a
     * decimal point survives the round trip.
     */
    public string $area_hectares = '';

    /**
     * The date the application was filed, as Y-m-d.
     */
    public string $filed_on = '';

    /**
     * Free text matched against the reference, both parties and the title.
     */
    #[Url(as: 'search', except: '')]
    public string $search = '';

    /**
     * The stage to narrow the queue to, or an empty string for all of them.
     */
    #[Url(as: 'stage', except: '')]
    public string $stage = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStage(): void
    {
        $this->resetPage();
    }

    /**
     * Drop both filters and return to the first page.
     */
    public function clearFilters(): void
    {
        $this->reset('search', 'stage');
        $this->resetPage();
    }

    /**
     * The twelve months, keyed by number so the value stays a plain integer.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function monthOptions(): array
    {
        return [
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
        ];
    }

    /**
     * The oldest and newest year the filed-on picker will offer.
     *
     * @return array{int, int}
     */
    #[Computed]
    public function filedYearRange(): array
    {
        return [self::EARLIEST_YEAR, (int) now()->year];
    }

    /**
     * The instrument choices, keyed by enum value for the select.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function instrumentOptions(): array
    {
        $options = [];

        foreach (ClearanceStatement::instruments() as $instrument) {
            $options[$instrument->value] = $instrument->label();
        }

        return $options;
    }

    /**
     * The chosen instrument, or null while the field is still blank.
     */
    #[Computed]
    public function instrumentCase(): ?ClearanceStatement
    {
        return ClearanceStatement::tryFrom($this->instrument);
    }

    /**
     * Whether the chosen instrument leaves nobody on the transferring side,
     * as a settlement of an estate and a self-adjudication do.
     */
    #[Computed]
    public function instrumentHasNoTransferor(): bool
    {
        return $this->instrumentCase?->hasNoTransferor() ?? false;
    }

    /**
     * Whether the chosen instrument accepts only one transferee, which a
     * self-adjudication does.
     */
    #[Computed]
    public function instrumentAllowsOneTransferee(): bool
    {
        return $this->instrumentCase?->allowsOneTransfereeOnly() ?? false;
    }

    /**
     * Keep the rows legal when the instrument changes: a self-adjudication
     * keeps the first transferee and drops any others.
     */
    public function updatedInstrument(): void
    {
        if ($this->instrumentAllowsOneTransferee && count($this->transferees) > 1) {
            $this->transferees = [$this->transferees[0]];
        }

        $this->resetValidation(['instrument', 'transferors', 'transferors.*', 'transferees', 'transferees.*']);
    }

    /**
     * Add a blank transferor row.
     */
    public function addTransferor(): void
    {
        $this->transferors[] = '';
    }

    /**
     * Drop one transferor row, keeping the rows that are left numbered from 0.
     */
    public function removeTransferor(int $index): void
    {
        $this->transferors = $this->withoutName($this->transferors, $index);
    }

    /**
     * Add a blank transferee row.
     */
    public function addTransferee(): void
    {
        $this->transferees[] = '';
    }

    /**
     * Drop one transferee row, keeping the rows that are left numbered from 0.
     */
    public function removeTransferee(int $index): void
    {
        $this->transferees = $this->withoutName($this->transferees, $index);
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    private function withoutName(array $names, int $index): array
    {
        unset($names[$index]);

        return array_values($names) ?: [''];
    }

    /**
     * Reset the form so it is ready to open an application.
     */
    public function startCreate(): void
    {
        $this->transferors = [''];
        $this->transferees = [''];
        $this->instrument = '';
        $this->title_number = '';
        $this->tax_declaration_number = '';
        $this->survey_number = '';
        $this->lot_number = '';
        $this->location = '';
        $this->area_hectares = '';
        $this->filed_on = now()->toDateString();
        $this->resetValidation();
    }

    /**
     * Open an application and go straight to its checklist, which is the next
     * thing to work on.
     */
    public function saveApplication(): void
    {
        $transferorsOptional = $this->instrumentHasNoTransferor;

        $rules = [
            'instrument' => ['required', Rule::in(array_map(
                fn (ClearanceStatement $instrument): string => $instrument->value,
                ClearanceStatement::instruments(),
            ))],
            'transferors' => $transferorsOptional ? ['nullable', 'array'] : ['required', 'array', 'min:1'],
            'transferees' => ['required', 'array', 'min:1'],
            'transferors.*' => $transferorsOptional ? ['nullable', 'string', 'max:255'] : ['required', 'string', 'max:255'],
            'transferees.*' => ['required', 'string', 'max:255'],
            'title_number' => ['nullable', 'string', 'max:255'],
            'tax_declaration_number' => ['nullable', 'string', 'max:255'],
            'survey_number' => ['nullable', 'string', 'max:255'],
            'lot_number' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'area_hectares' => ['required', 'numeric', 'min:0.0001', 'max:9999'],
            'filed_on' => ['required', 'date_format:Y-m-d'],
        ];

        if ($this->instrumentAllowsOneTransferee) {
            $rules['transferees'][] = 'max:1';
        }

        $validated = $this->validate($rules);

        $application = ClearanceApplication::query()->create([
            'reference' => $this->nextReference(),
            'instrument' => $validated['instrument'],
            // The model writes the first name into `transferor_name` and keeps
            // the whole list, so the queue and the heading can read one column.
            'transferors' => ClearanceApplication::cleanNames($validated['transferors'] ?? []),
            'transferees' => ClearanceApplication::cleanNames($validated['transferees']),
            // A blank number is stored as null, not as an empty string, so
            // "has a title" stays a single question to ask of the column.
            'title_number' => $this->nullWhenBlank($validated['title_number'] ?? null),
            'tax_declaration_number' => $this->nullWhenBlank($validated['tax_declaration_number'] ?? null),
            'survey_number' => $this->nullWhenBlank($validated['survey_number'] ?? null),
            'lot_number' => $this->nullWhenBlank($validated['lot_number'] ?? null),
            'location' => $this->nullWhenBlank($validated['location'] ?? null),
            'area_hectares' => $validated['area_hectares'],
            'stage' => ClearanceStage::Receiving,
            'filed_on' => $validated['filed_on'],
        ]);

        $this->reset('transferors', 'transferees', 'instrument', 'title_number', 'tax_declaration_number', 'survey_number', 'lot_number', 'location', 'area_hectares', 'filed_on');
        $this->resetValidation();

        $this->dispatch('modal-saved', 'application-form');
        $this->dispatch('toast', message: 'Clearance application '.$application->reference.' opened.');

        $this->redirect(route('admin.clearance.show', $application), navigate: true);
    }

    /**
     * Whether anything is currently narrowing the queue.
     */
    #[Computed]
    public function isFiltered(): bool
    {
        return $this->searchTerm() !== '' || $this->stageFilter() !== null;
    }

    /**
     * The stages offered by the filter, keyed by their stored value.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function stageOptions(): array
    {
        $options = [];

        foreach (ClearanceStage::cases() as $stage) {
            $options[$stage->value] = $stage->label();
        }

        return $options;
    }

    /**
     * How many papers the AO 4 checklist has in total.
     */
    public function totalRequirements(): int
    {
        return count(ClearanceRequirement::cases());
    }

    /**
     * The applications matching the current filters, newest filing first, with
     * how much of the checklist each one already has.
     *
     * @return LengthAwarePaginator<int, ClearanceApplication>
     */
    #[Computed]
    public function applications(): LengthAwarePaginator
    {
        $stage = $this->stageFilter();

        return ClearanceApplication::query()
            ->withCount([
                'requirements as received_requirements_count' => fn (Builder $query) => $query->where('status', ClearanceRequirementStatus::Received),
                'requirements as waived_requirements_count' => fn (Builder $query) => $query->where('status', ClearanceRequirementStatus::NotApplicable),
            ])
            ->when($this->searchTerm() !== '', function (Builder $query): void {
                $term = '%'.$this->likePattern($this->searchTerm()).'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query->whereRaw("reference LIKE ? ESCAPE '\\'", [$term])
                        ->orWhereRaw("transferor_name LIKE ? ESCAPE '\\'", [$term])
                        ->orWhereRaw("transferee_name LIKE ? ESCAPE '\\'", [$term])
                        // The full party lists, so a co-owner who is not the first
                        // name is still found.
                        ->orWhereRaw("transferors LIKE ? ESCAPE '\\'", [$term])
                        ->orWhereRaw("transferees LIKE ? ESCAPE '\\'", [$term])
                        ->orWhereRaw("title_number LIKE ? ESCAPE '\\'", [$term]);
                });
            })
            ->when($stage !== null, fn (Builder $query) => $query->where('stage', $stage))
            ->orderByDesc('filed_on')
            ->orderByDesc('id')
            ->paginate(15);
    }

    /**
     * The trimmed search term, or an empty string when the box holds only spaces.
     */
    private function searchTerm(): string
    {
        return trim($this->search);
    }

    /**
     * Escape LIKE wildcards so a literal % or _ is matched literally.
     */
    private function likePattern(string $term): string
    {
        return addcslashes($term, '\\%_');
    }

    /**
     * The requested stage, or null when unfiltered or not a real stage.
     */
    private function stageFilter(): ?ClearanceStage
    {
        return ClearanceStage::tryFrom($this->stage);
    }

    /**
     * Turn a blank form value into null, so an empty number is not stored.
     */
    private function nullWhenBlank(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }

    /**
     * The next reference in this year's series, e.g. LTC-2026-0004.
     */
    private function nextReference(): string
    {
        $prefix = 'LTC-'.now()->year.'-';

        $last = ClearanceApplication::query()
            ->where('reference', 'like', $prefix.'%')
            ->orderByDesc('reference')
            ->value('reference');

        $next = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        while (true) {
            $reference = $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);

            if (! ClearanceApplication::query()->where('reference', $reference)->exists()) {
                return $reference;
            }

            $next++;
        }
    }
};
?>

<div class="px-4 py-10 sm:px-6 lg:px-8">
    <header class="sm:flex sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-medium tracking-wide text-brand-600 uppercase dark:text-brand-300">
                A.O. No. 04, s. 2021 &middot; MARO
            </p>

            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                DAR Clearance
            </h1>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-300">
                @php($total = $this->applications->total())
                {{ $total }} {{ Str::plural('application', $total) }} {{ $this->isFiltered ? 'match your filters.' : 'for land transfer clearance.' }}
            </p>
        </div>

        <div class="mt-4 sm:mt-0">
            <button
                type="button"
                x-on:click="$wire.startCreate().then(() => $dispatch('modal-open', 'application-form')).catch(() => {})"
                class="inline-flex items-center rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-500"
            >
                New application
            </button>
        </div>
    </header>

    <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="relative sm:w-96">
            <label for="clearance-search" class="sr-only">Search clearance applications</label>

            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 dark:text-gray-300">
                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                </svg>
            </span>

            <input
                id="clearance-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Search reference, party or title"
                autocomplete="off"
                class="w-full rounded-lg border border-gray-300 bg-white py-2 pr-3 pl-9 text-sm text-gray-900 shadow-xs placeholder-gray-500 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-hidden [&::-webkit-search-cancel-button]:appearance-none dark:border-gray-700 dark:bg-white/5 dark:text-white dark:placeholder-gray-300"
            />
        </div>

        <div class="flex items-center gap-3">
            <label for="stage" class="sr-only">Filter by stage</label>

            <div class="w-full sm:w-56">
                <x-form.select name="stage" :options="$this->stageOptions" placeholder="All stages" live />
            </div>

            @if ($this->isFiltered)
                <button
                    type="button"
                    wire:click="clearFilters"
                    class="shrink-0 text-sm font-medium text-brand-600 hover:underline dark:text-brand-300"
                >
                    Clear filters
                </button>
            @endif
        </div>
    </div>

    <div class="scroll-hover mt-4 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-800">
            <thead class="bg-gray-50 dark:bg-gray-950">
                <tr>
                    <th scope="col" class="px-4 py-3 text-left font-medium whitespace-nowrap text-gray-500 dark:text-gray-300">Reference</th>
                    <th scope="col" class="px-4 py-3 text-left font-medium whitespace-nowrap text-gray-500 dark:text-gray-300">Parties</th>
                    <th scope="col" class="px-4 py-3 text-left font-medium whitespace-nowrap text-gray-500 dark:text-gray-300">Land</th>
                    <th scope="col" class="px-4 py-3 text-left font-medium whitespace-nowrap text-gray-500 dark:text-gray-300">Stage</th>
                    <th scope="col" class="px-4 py-3 text-left font-medium whitespace-nowrap text-gray-500 dark:text-gray-300">Papers</th>
                    <th scope="col" class="px-4 py-3 text-left font-medium whitespace-nowrap text-gray-500 dark:text-gray-300">Filed</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium whitespace-nowrap text-gray-500 dark:text-gray-300">
                        <span class="sr-only">Actions</span>
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                @forelse ($this->applications as $application)
                    <tr wire:key="application-{{ $application->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-950">
                        <td class="px-4 py-3 font-medium whitespace-nowrap text-gray-900 dark:text-white">
                            <a
                                href="{{ route('admin.clearance.show', $application) }}"
                                wire:navigate
                                class="hover:text-brand-600 hover:underline dark:hover:text-brand-300"
                            >
                                {{ $application->reference }}
                            </a>
                        </td>
                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                            @if ($application->transferorNames() === [])
                                <span class="block text-gray-900 dark:text-white">{{ $application->transfereesLabel() }}</span>
                            @else
                                <span class="block text-gray-900 dark:text-white">{{ $application->transferorsLabel() }}</span>
                                <span class="block text-xs text-gray-500 dark:text-gray-400">to {{ $application->transfereesLabel() }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-600 dark:text-gray-300">
                            {{-- The parcel line is the way into Form No. 1, where it is edited. --}}
                            <a
                                href="{{ route('admin.clearance.show', $application) }}"
                                wire:navigate
                                class="block rounded-md hover:text-brand-700 dark:hover:text-brand-300"
                            >
                                <span class="block hover:underline">{{ $application->title_number ?? 'Untitled' }}</span>
                                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $application->formattedArea() }} ha</span>

                                @if (($landNumbers = $application->landNumbers()) !== null)
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $landNumbers }}</span>
                                @endif
                            </a>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="inline-flex rounded-md bg-brand-50 px-2 py-1 text-xs font-medium text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">
                                {{ $application->stage->label() }}
                            </span>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="tabular-nums text-gray-600 dark:text-gray-300">
                                {{ $application->received_requirements_count }} of {{ $this->totalRequirements() - $application->waived_requirements_count }}
                            </span>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-600 dark:text-gray-300">
                            {{ $application->filed_on->toFormattedDateString() }}
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a
                                href="{{ route('admin.clearance.show', $application) }}"
                                wire:navigate
                                class="font-medium text-gray-600 hover:text-gray-900 hover:underline dark:text-gray-300 dark:hover:text-white"
                            >
                                Open
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-16 text-center text-gray-500 dark:text-gray-300">
                            @if ($this->isFiltered)
                                No applications match your filters.
                                <button
                                    type="button"
                                    wire:click="clearFilters"
                                    class="font-medium text-brand-600 hover:underline dark:text-brand-300"
                                >
                                    Clear filters
                                </button>
                            @else
                                No clearance applications yet.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($this->applications->hasPages())
        <div class="mt-6">
            {{ $this->applications->links() }}
        </div>
    @endif

    <x-modal
        id="application-form"
        title="New clearance application"
        description="One application covers one transfer of one parcel. Its two LTC forms open next, and the details entered here carry into both."
    >
        <form id="application-form-element" wire:submit="saveApplication" class="space-y-5">
            <x-form.field label="Instrument being used" name="instrument" required hint="The deed that carries the transfer. It decides who has to be named on each side.">
                <x-form.select name="instrument" :options="$this->instrumentOptions" placeholder="Choose the instrument" live required />
            </x-form.field>

            <div class="grid gap-5 sm:grid-cols-2">
                <x-form.names
                    label="Transferors"
                    name="transferors"
                    :items="$transferors"
                    add-method="addTransferor"
                    remove-method="removeTransferor"
                    add-label="Add another transferor"
                    :required="! $this->instrumentHasNoTransferor"
                    :hint="$this->instrumentHasNoTransferor ? 'Not needed for this instrument — the estate itself is giving up the land.' : null"
                />

                <x-form.names
                    label="Transferees"
                    name="transferees"
                    :items="$transferees"
                    add-method="addTransferee"
                    remove-method="removeTransferee"
                    add-label="Add another transferee"
                    :multiple="! $this->instrumentAllowsOneTransferee"
                    :hint="$this->instrumentAllowsOneTransferee ? 'A self-adjudication names one heir only.' : null"
                    required
                />
            </div>

            <p class="text-sm text-gray-500 dark:text-gray-300">
                The landholding can be completed here or later on LTC Form No. 1: both edit the same
                record, and it is what LTC Form No. 2 certifies and prints.
            </p>

            <div class="grid gap-5 sm:grid-cols-2">
                <x-form.field label="Title number" name="title_number">
                    <x-form.input name="title_number" autocomplete="off" placeholder="OCT / TCT number" />
                </x-form.field>

                <x-form.field label="Area (hectares)" name="area_hectares" required>
                    <x-form.input name="area_hectares" autocomplete="off" placeholder="e.g. 2.5" />
                </x-form.field>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <x-form.field label="Tax declaration no." name="tax_declaration_number">
                    <x-form.input name="tax_declaration_number" autocomplete="off" placeholder="e.g. TD-2026-00123" />
                </x-form.field>

                <x-form.field label="Survey no." name="survey_number">
                    <x-form.input name="survey_number" autocomplete="off" placeholder="e.g. PSD-123456" />
                </x-form.field>
            </div>

            <x-form.field label="Lot no." name="lot_number">
                <x-form.input name="lot_number" autocomplete="off" placeholder="e.g. 1234" />
            </x-form.field>

            <x-form.field label="Location" name="location">
                <x-form.input name="location" autocomplete="off" placeholder="e.g. Barangay Nueva Visaya, Maco" />
            </x-form.field>

            <x-form.date-picker
                name="filed_on"
                label="Filed on"
                required
                :months="$this->monthOptions"
                :min-year="$this->filedYearRange[0]"
                :max-year="$this->filedYearRange[1]"
            />
        </form>

        <x-slot:footer>
            <button
                type="button"
                x-on:click="$refs.dialog.close()"
                class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10"
            >
                Cancel
            </button>

            <button
                type="submit"
                form="application-form-element"
                class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-500"
            >
                Open application
            </button>
        </x-slot:footer>
    </x-modal>
</div>
