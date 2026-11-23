<?php

use App\Enums\ClearanceStage;
use App\Enums\MarpoCertificationItem;
use App\Models\ClearanceApplication;
use App\Models\ClearanceMarpoCheck;
use Carbon\CarbonInterface;
use Livewire\Component;

new class extends Component {
    public ClearanceApplication $application;

    public function mount(ClearanceApplication $application): void
    {
        $this->application = $application->loadMissing('requirements', 'marpoChecks');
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
            'certified_on' => now()->toDateString(),
        ]);

        $this->dispatch('toast', message: 'LTC Form No. 2 issued for '.$this->application->reference.'.');
    }

    /**
     * The date the certification is dated: the day it was issued, or today
     * while it is still being prepared.
     */
    public function issueDate(): CarbonInterface
    {
        return $this->application->certified_on ?? now();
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

<div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8 print:max-w-none print:p-0">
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
                {{ $application->transferor_name }} to {{ $application->transferee_name }}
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

        <div class="mt-4 flex flex-wrap gap-3 sm:mt-0">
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
        The paper itself. It stays black on white in either theme, because it is
        a document rather than part of the interface. `print:` drops the sheet's
        shadow and margins so the printer's own margins are the only ones.
    --}}
    <article class="mx-auto mt-8 max-w-[210mm] bg-white p-[16mm] font-serif text-[15px] leading-7 text-gray-900 shadow-xl ring-1 ring-gray-200 print:mt-0 print:max-w-none print:p-0 print:text-[12.5px] print:leading-6 print:text-black print:shadow-none print:ring-0">
        <header class="text-center leading-5">
            <p>Republic of the Philippines</p>
            <p class="font-bold tracking-wide">DEPARTMENT OF AGRARIAN REFORM</p>
            <p>Region XI</p>
            <p>Province of Davao de Oro</p>

            <h2 class="mt-8 text-base font-bold tracking-[0.25em] underline underline-offset-4">
                MARPO CERTIFICATION
            </h2>
        </header>

        <p class="mt-8 indent-10 text-left">
            THIS IS TO CERTIFY that the identified land registered in the name of
            <span class="inline-block min-w-56 border-b border-gray-600 px-1 text-center align-baseline">{{ $application->transferor_name }}</span>
            covered by TCT/OCT No.
            <span class="inline-block min-w-32 border-b border-gray-600 px-1 text-center align-baseline">{{ $application->title_number }}</span>,
            with Lot No.
            <span class="inline-block min-w-20 border-b border-gray-600 px-1 text-center align-baseline">{{ $application->lot_number }}</span>,
            Approved Survey Plan No.
            <span class="inline-block min-w-32 border-b border-gray-600 px-1 text-center align-baseline">{{ $application->survey_number }}</span>,
            an area of
            <span class="inline-block min-w-24 border-b border-gray-600 px-1 text-center align-baseline">{{ $application->formattedArea() }}</span>
            (hectares), more or less and located at
            <span class="inline-block min-w-56 border-b border-gray-600 px-1 text-center align-baseline">{{ $application->location }}</span>
            or declared under Tax Declaration (TD) No.
            <span class="inline-block min-w-40 border-b border-gray-600 px-1 text-center align-baseline">{{ $application->tax_declaration_number }}</span>
            had undergone verification from available records of this office, and
            results of field investigation conducted state, as follows:
        </p>

        <ol class="mt-4 list-decimal space-y-2.5 pl-6 marker:font-semibold">
            @foreach (MarpoCertificationItem::cases() as $item)
                <li>
                    <label class="flex cursor-pointer items-start gap-2.5">
                        <input
                            type="checkbox"
                            wire:click="toggleItem('{{ $item->value }}')"
                            @checked($this->isTicked($item))
                            class="mt-1.5 size-3.5 shrink-0 cursor-pointer accent-black print:mt-1"
                        />

                        <span>
                            {{ $item->label() }}

                            @if (filled($this->remarkFor($item)))
                                <span class="mt-1 block text-[13px] italic">
                                    Remarks: {{ $this->remarkFor($item) }}
                                </span>
                            @endif
                        </span>
                    </label>
                </li>
            @endforeach
        </ol>

        <p class="mt-6 indent-10">
            <span class="font-bold">THIS CERTIFICATION</span> is issued and valid
            only as requisite in the processing of the application/request for the
            Issuance of Land Transfer Clearance (LTC).
        </p>

        <p class="mt-6 indent-10">
            Issued this
            <span class="inline-block min-w-14 border-b border-gray-600 px-1 text-center align-baseline">{{ $this->issueDay() }}</span>
            day of
            <span class="inline-block min-w-32 border-b border-gray-600 px-1 text-center align-baseline">{{ $this->issueDate()->format('F') }}</span>,
            <span class="inline-block min-w-16 border-b border-gray-600 px-1 text-center align-baseline">{{ $this->issueDate()->year }}</span>
            at DAR Municipal Office of Maco, Davao de Oro Province, Philippines.
        </p>

        <div class="mt-16 flex flex-col items-center print:mt-10 print:break-inside-avoid">
            <span class="w-80 border-b border-gray-600 print:w-72"></span>

            <p class="mt-1 text-sm font-semibold">Municipal Agrarian Reform Program Officer</p>
        </div>

        <div class="mt-10 text-xs leading-5 print:break-inside-avoid">
            <p class="font-semibold">Copy Distribution:</p>
            <p>Original - PARPO/LTC Folder</p>
            <p>Duplicate - Applicant</p>
            <p>Triplicate - MARPO/Designated Personnel</p>
        </div>
    </article>
</div>
