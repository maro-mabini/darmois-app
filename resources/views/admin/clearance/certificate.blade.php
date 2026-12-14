<?php

use App\Enums\ClearanceStage;
use App\Enums\MarpoCertificationItem;
use App\Models\ClearanceApplication;
use App\Models\ClearanceMarpoCheck;
use App\Models\Staff;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Component;

new class extends Component {
    public ClearanceApplication $application;

    /**
     * The day the form is dated, as typed on it: Y-m-d.
     */
    public ?string $issuedOn = null;

    public function mount(ClearanceApplication $application): void
    {
        $this->application = $application->loadMissing('requirements', 'marpoChecks');
        $this->issuedOn = ($application->certified_on ?? now())->toDateString();
    }

    /**
     * Whether a statement carries a tick on the form.
     */
    public function isTicked(MarpoCertificationItem $item): bool
    {
        return $this->checkFor($item) !== null;
    }

    /**
     * The basis noted under a statement, or null when none was written.
     */
    public function remarkFor(MarpoCertificationItem $item): ?string
    {
        return $this->checkFor($item)?->remark;
    }

    private function checkFor(MarpoCertificationItem $item): ?ClearanceMarpoCheck
    {
        return $this->application->marpoChecks->first(
            fn (ClearanceMarpoCheck $check): bool => $check->item === $item,
        );
    }

    /**
     * Tick or untick one statement, saving it as it happens.
     *
     * The two tenant statements say opposite things, so ticking one clears the
     * other: a certification cannot claim both that tenants are on the land and
     * that none are.
     */
    public function toggleItem(string $item): void
    {
        $case = MarpoCertificationItem::tryFrom($item);

        if ($case === null) {
            return;
        }

        $existing = $this->application->marpoChecks->first(
            fn (ClearanceMarpoCheck $check): bool => $check->item === $case,
        );

        if ($existing !== null) {
            $existing->delete();
            $this->application->load('marpoChecks');

            return;
        }

        $opposite = $case->opposite();

        if ($opposite !== null) {
            $this->application->marpoChecks()
                ->where('item', $opposite->value)
                ->delete();
        }

        $this->application->marpoChecks()->create(['item' => $case]);
        $this->application->load('marpoChecks');
    }

    /**
     * Issue LTC Form No. 2 and close the MARO leg.
     *
     * The certification is only issued once the client's folder is complete,
     * so an incomplete folder is refused rather than quietly certified.
     */
    public function issue(): void
    {
        if ($this->application->stage !== ClearanceStage::Receiving) {
            return;
        }

        $this->application->load('requirements');

        if (! $this->application->isRequirementsComplete()) {
            $this->dispatch('toast', message: 'Some requirements are still outstanding, so LTC Form No. 2 cannot be issued yet.');

            return;
        }

        $this->application->update([
            'stage' => ClearanceStage::Certified,
            'certified_on' => $this->issueDate()->toDateString(),
        ]);

        $this->dispatch('toast', message: 'LTC Form No. 2 issued for '.$this->application->reference.'.');
    }

    /**
     * The date the certification is dated: the day typed on the form, so the
     * office can date it by hand rather than by when the record was made.
     */
    public function issueDate(): CarbonInterface
    {
        $typed = $this->parseDate($this->issuedOn);

        if ($typed !== null) {
            return Carbon::parse($typed);
        }

        return $this->application->certified_on ?? now();
    }

    /**
     * Keep a certified form's recorded issue date in step with the date typed
     * on it. Before it is issued the typed date is only what will print, and
     * issuing it stores that day.
     */
    public function updatedIssuedOn(): void
    {
        if ($this->application->stage !== ClearanceStage::Certified) {
            return;
        }

        $date = $this->parseDate($this->issuedOn);

        if ($date === null) {
            return;
        }

        $this->application->update(['certified_on' => $date]);
    }

    /**
     * Read a date input as Y-m-d, or null when it is blank or not a real date.
     */
    private function parseDate(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed !== false && $parsed->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * The day with its English ordinal, as the form writes it: "18th".
     */
    public function issueDay(): string
    {
        $day = $this->issueDate()->day;

        if ($day % 100 >= 11 && $day % 100 <= 13) {
            return $day.'th';
        }

        return $day.match ($day % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };
    }
};
?>

<div class="mx-auto max-w-[8.5in] px-4 py-10 sm:px-6 lg:px-8 print:max-w-none print:p-0">
    <nav class="text-sm print:hidden">
        <a
            href="{{ route('admin.clearance.show', $application) }}"
            wire:navigate
            class="inline-flex items-center gap-1.5 font-medium text-gray-500 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white"
        >
            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>

            {{ $application->reference }}
        </a>
    </nav>

    <header class="mt-4 sm:flex sm:items-end sm:justify-between print:hidden">
        <div>
            <p class="text-xs font-medium tracking-wide text-brand-600 uppercase dark:text-brand-300">
                MARPO certification
            </p>

            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                LTC Form No. 2
            </h1>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-300">
                {{ $application->partiesLine() }}
                &middot; {{ $application->title_number ?? 'Untitled' }}
                &middot; {{ $application->formattedArea() }} ha
            </p>

            @if ($application->stage === ClearanceStage::Certified)
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-300">
                    Issued {{ $application->certified_on?->toFormattedDateString() }}.
                </p>
            @elseif (! $application->isRequirementsComplete())
                <p class="mt-1 text-sm text-amber-700 dark:text-amber-300">
                    Some requirements are still outstanding. The form can be prepared, but not issued yet.
                </p>
            @endif
        </div>

        <div class="mt-4 flex flex-wrap items-end gap-3 sm:mt-0">
            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300">
                <span class="mb-1 block">Issued on</span>

                <input
                    type="date"
                    wire:model.live="issuedOn"
                    class="block rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-900 shadow-xs dark:border-gray-700 dark:bg-white/5 dark:text-gray-200"
                />
            </label>

            <button
                type="button"
                x-on:click="window.print()"
                class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10"
            >
                Print
            </button>

            @if ($application->stage === ClearanceStage::Receiving)
                <button
                    type="button"
                    wire:click="issue"
                    class="inline-flex items-center rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-500"
                >
                    Issue LTC Form No. 2
                </button>
            @endif
        </div>
    </header>

    {{--
        The paper itself, laid out to the Word master on folio (long bond),
        8.5 by 13 inches: half an inch at the top where the form's own name sits
        as a running header, an inch on the other three sides, Calibri at 12pt,
        and the blocks in the same order. It stays black on white in either
        theme because it is a document rather than part of the interface;
        `print:` drops the sheet's shadow, padding and page margins so the
        `@page ltc-form` rule supplies the margins the master was set up with,
        and keeps the printable height so the copy distribution stays a footer.
    --}}
    <article class="ltc-sheet mx-auto mt-8 flex w-[8.5in] max-w-full min-h-[13in] flex-col bg-white px-[1in] pt-[0.5in] pb-[1in] font-form text-[12pt] leading-[1.15] text-black shadow-xl ring-1 ring-gray-200 print:mt-0 print:min-h-[11.5in] print:w-auto print:max-w-none print:p-0 print:shadow-none print:ring-0">
        {{--
            The header as the printed form carries it: the form's own name on
            the first line, then the letterhead as a single band with the DAR
            seal at the left edge, the office's four lines in the middle, and
            the Bagong Pilipinas mark at the right. Both logos are the same
            size, squared to the height of the office lines and centred on
            them, so the band reads as one row rather than three differently
            sized pieces.
        --}}
        <header>
            <p class="text-right text-[11pt] leading-[1.15]">LTC Form No. 2</p>

            <div class="mt-[0.08in] flex items-center gap-[0.14in] leading-[1.15]">
                <img
                    src="{{ asset('storage/dar_logo_large.png') }}"
                    alt="Department of Agrarian Reform seal"
                    class="h-[0.77in] w-[0.77in] shrink-0 object-contain"
                />

                <div class="flex h-[0.77in] flex-1 flex-col justify-center">
                    <p>Republic of the Philippines</p>
                    <p class="font-bold">DEPARTMENT OF AGRARIAN REFORM</p>
                    <p>Region XI, Province of Davao de Oro</p>
                    <p>Municipal Agrarian Reform Office of Mabini</p>
                </div>

                <img
                    src="{{ asset('storage/bagong_pilipinas_logo.png') }}"
                    alt="Bagong Pilipinas"
                    class="h-[0.77in] w-[0.77in] shrink-0 object-contain"
                />
            </div>
        </header>

        <h2 class="mt-[0.24in] mb-[0.08in] text-center text-[16pt] leading-[1.15] font-bold">MARPO CERTIFICATION</h2>

        {{--
            The values are set in semibold rather than on ruled blanks, so the
            filled sentence reads as one piece of prose and the parcel is not
            underlined as if it were a gap waiting to be written in.
        --}}
        @php($transferorCount = count($application->transferorNames()))

        <p class="mt-[0.16in] indent-[0.5in] text-justify">
            <span class="font-bold">THIS IS TO CERTIFY</span> that the identified land registered in the {{ $transferorCount > 1 ? 'names' : 'name' }} of
            <span class="font-semibold">{{ $application->transferorsLabel(uppercase: true) }}</span>
            covered by TCT/OCT No.
            <span class="font-semibold">{{ $application->title_number }}</span>,
            with Lot No.
            <span class="font-semibold">{{ $application->lot_number }}</span>,
            Approved Survey Plan No.
            <span class="font-semibold">{{ $application->survey_number }}</span>,
            an area of
            <span class="font-semibold">{{ $application->formattedArea() }}</span>
            (hectares), more or less and located at
            <span class="font-semibold">{{ $application->location }}</span>
            or declared under Tax Declaration (TD) No.
            <span class="font-semibold">{{ $application->tax_declaration_number }}</span>
            had undergone verification from available records of this office, and results of field investigation conducted state, as follows (Please check appropriate box):
        </p>

        {{-- Unordered: the box that marks a statement is the only marker. --}}
        <ul class="mt-[0.1in] space-y-[0.08in] pl-[0.5in]">
            @foreach (MarpoCertificationItem::cases() as $item)
                @php($ticked = $this->isTicked($item))
                <li wire:key="marpo-item-{{ $item->value }}" class="flex items-start gap-[0.1in]">
                    <button
                        type="button"
                        wire:click="toggleItem('{{ $item->value }}')"
                        aria-pressed="{{ $ticked ? 'true' : 'false' }}"
                        aria-label="Mark statement {{ $loop->iteration }} as true"
                        class="mt-[0.035in] inline-flex size-[0.14in] shrink-0 cursor-pointer items-center justify-center border border-black bg-white text-[9pt] leading-none print:cursor-default"
                    >
                        {{ $ticked ? '✓' : '×' }}
                    </button>

                    <span class="min-w-0 flex-1">
                        {{ $item->label() }}

                        @if (filled($this->remarkFor($item)))
                            <span class="mt-[0.02in] block text-[11pt] italic">
                                Remarks: {{ $this->remarkFor($item) }}
                            </span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>

        <p class="mt-[0.14in] indent-[0.5in] text-justify">
            <span class="font-bold">THIS CERTIFICATION</span> is issued and valid
            only as requisite in the processing of the application/request for the
            Issuance of Land Transfer Clearance (LTC).
        </p>

        <p class="mt-[0.14in] indent-[0.5in] text-justify">
            Issued this
            <span class="font-semibold">{{ $this->issueDay() }}</span>
            day of
            <span class="font-semibold">{{ $this->issueDate()->format('F') }}</span>,
            <span class="font-semibold">{{ $this->issueDate()->year }}</span>
            at DAR Municipal Office of Mabini, Cuambog, Mabini, Davao de Oro Province, Philippines.
        </p>

        @php($signatory = Staff::signatory())

        <div class="mt-[0.5in] ml-[2.95in] text-center">
            @if ($signatory !== null)
                <p class="font-bold">{{ Str::upper($signatory->name) }}</p>
            @endif

            <p>{{ $signatory?->signatureTitle() ?? Staff::MARPO }}</p>
        </div>

        {{-- The footer: pushed to the bottom of the sheet, above the page's bottom margin. --}}
        <div class="mt-auto pt-[0.5in] text-[10pt] leading-[1.15]">
            <p class="font-bold">Copy Distribution:</p>
            <p>Original – PARPO/LTC Folder</p>
            <p>Duplicate – Applicant</p>
            <p>Triplicate – MARPO/Designated Personnel</p>
        </div>
    </article>
</div>
