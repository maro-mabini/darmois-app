<?php

use App\Enums\ClearanceRequirement;
use App\Enums\ClearanceRequirementGroup;
use App\Enums\ClearanceRequirementStatus;
use App\Enums\ClearanceStage;
use App\Enums\ClearanceStatement;
use App\Enums\ClearanceStatementStatus;
use App\Enums\MarpoCertificationItem;
use App\Models\ClearanceApplication;
use App\Models\ClearanceMarpoCheck;
use App\Models\ClearanceRequirementCheck;
use App\Models\ClearanceStatementCheck;
use Carbon\CarbonInterface;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    /**
     * The oldest year offered by the filed-on date picker.
     */
    private const EARLIEST_YEAR = 1850;

    /**
     * How long a remark may be, so a pasted document is refused rather than
     * stored whole.
     */
    private const REMARK_MAX_LENGTH = 1000;

    /**
     * How long a typed instrument name may be, matching the column.
     */
    private const OTHER_INSTRUMENT_MAX_LENGTH = 255;

    public ClearanceApplication $application;

    /**
     * The parties as editable rows. A transfer can name several owners on
     * either side, so both are lists rather than a single name.
     *
     * @var array<int, string>
     */
    public array $transferors = [''];

    /**
     * @var array<int, string>
     */
    public array $transferees = [''];

    /**
     * The instrument the transfer is carried out with, as its enum value.
     * Chosen when the application was opened, and editable here because
     * everything on the page is one record.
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

    public string $area_hectares = '';

    public string $filed_on = '';

    /**
     * The note in each paper's box, keyed by requirement value.
     *
     * Kept apart from the checklist rows so a paper that has not arrived can
     * still carry a note without pretending to be received.
     *
     * @var array<string, string>
     */
    public array $remarks = [];

    /**
     * The instrument typed for each paper that offers one, keyed by
     * requirement value. Only the deed uses it today.
     *
     * @var array<string, string>
     */
    public array $otherInstruments = [];

    /**
     * The basis noted under each certification statement, keyed by item value.
     *
     * @var array<string, string>
     */
    public array $marpoRemarks = [];

    public function mount(ClearanceApplication $application): void
    {
        $this->application = $application->loadMissing('requirements', 'statementChecks', 'marpoChecks');

        $this->startEdit();
        $this->syncRemarks();
        $this->syncOtherInstruments();
        $this->syncMarpoRemarks();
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
    public function dateYearRange(): array
    {
        return [self::EARLIEST_YEAR, (int) now()->year];
    }

    /**
     * The length the remark box stops at, matching the server-side limit.
     */
    #[Computed]
    public function remarkMaxLength(): int
    {
        return self::REMARK_MAX_LENGTH;
    }

    /**
     * The length the instrument box stops at, matching the column.
     */
    #[Computed]
    public function otherInstrumentMaxLength(): int
    {
        return self::OTHER_INSTRUMENT_MAX_LENGTH;
    }

    /**
     * Save one tick as it happens, so the checklist outlives the page.
     *
     * The table only holds the papers that are in, so clearing a tick drops its
     * row rather than storing a false one.
     */
    public function toggle(string $requirement): void
    {
        $case = ClearanceRequirement::tryFrom($requirement);

        if ($case === null) {
            return;
        }

        $check = $this->checkFor($case);

        if ($check !== null && $check->status === ClearanceRequirementStatus::Received) {
            $check->delete();

            // The marks inside a paper go with it once the paper itself is
            // taken off the folder, so a later re-tick starts clean.
            $this->application->statementChecks()
                ->whereIn('statement', array_map(
                    fn (ClearanceStatement $statement): string => $statement->value,
                    $case->statements(),
                ))
                ->delete();
        } elseif ($check !== null) {
            $check->update(['status' => ClearanceRequirementStatus::Received]);
        } else {
            $this->application->requirements()->create([
                'requirement' => $case,
                'status' => ClearanceRequirementStatus::Received,
            ]);
        }

        $this->application->load('requirements', 'statementChecks');

        $this->syncRemarks();
        $this->syncOtherInstruments();
    }

    /**
     * Set a conditional paper aside, or put it back on the list.
     */
    public function toggleNotApplicable(string $requirement): void
    {
        $case = ClearanceRequirement::tryFrom($requirement);

        if ($case === null || ! $case->isConditional()) {
            return;
        }

        $check = $this->checkFor($case);

        if ($check !== null && $check->status === ClearanceRequirementStatus::NotApplicable) {
            $check->delete();
        } else {
            $this->application->requirements()->updateOrCreate(
                ['requirement' => $case],
                [
                    'status' => ClearanceRequirementStatus::NotApplicable,
                    'received_on' => null,
                    'issued_on' => null,
                ],
            );
        }

        $this->application->load('requirements', 'statementChecks');

        $this->syncRemarks();
        $this->syncOtherInstruments();
    }

    /**
     * Record one statement inside an affidavit as present or missing, or clear
     * the mark when the same box is pressed again.
     */
    public function markStatement(string $statement, string $status): void
    {
        $case = ClearanceStatement::tryFrom($statement);
        $newStatus = ClearanceStatementStatus::tryFrom($status);

        if ($case === null || $newStatus === null) {
            return;
        }

        $check = $this->statementCheckFor($case);

        if ($check !== null && $check->status === $newStatus) {
            $check->delete();
        } else {
            $this->application->statementChecks()->updateOrCreate(
                ['statement' => $case],
                ['status' => $newStatus],
            );
        }

        $this->application->load('statementChecks');
    }

    /**
     * Save a note when its box loses focus.
     *
     * A note is allowed on a paper that has not arrived yet, so the row is kept
     * with the missing status rather than pretending the paper is in. Clearing
     * the note on such a row removes the row again, so "missing has no row"
     * still holds for everything that carries no note.
     */
    public function updatedRemarks(mixed $value, ?string $key = null): void
    {
        if ($key === null && is_array($value)) {
            foreach ($value as $remarkKey => $remarkValue) {
                $this->saveRemark((string) $remarkKey, $remarkValue);
            }

            return;
        }

        if (! is_string($key)) {
            return;
        }

        $this->saveRemark($key, $value);
    }

    /**
     * Save the instrument typed into a paper's box when it loses focus.
     *
     * Like a note, a name is allowed before the paper arrives, so the row is
     * kept with the missing status and removed again once the name is cleared
     * and nothing else is attached to it.
     */
    public function updatedOtherInstruments(mixed $value, ?string $key = null): void
    {
        if ($key === null && is_array($value)) {
            foreach ($value as $instrumentKey => $instrumentValue) {
                $this->saveOtherInstrument((string) $instrumentKey, $instrumentValue);
            }

            return;
        }

        if (! is_string($key)) {
            return;
        }

        $this->saveOtherInstrument($key, $value);
    }

    /**
     * Save the basis under a certification statement when its box loses focus.
     *
     * A note belongs to a tick, so a statement nobody ticked has nowhere for a
     * note to go and one typed anyway is dropped.
     */
    public function updatedMarpoRemarks(mixed $value, ?string $key = null): void
    {
        if ($key === null && is_array($value)) {
            foreach ($value as $itemKey => $itemValue) {
                $this->saveMarpoRemark((string) $itemKey, $itemValue);
            }

            return;
        }

        if (! is_string($key)) {
            return;
        }

        $this->saveMarpoRemark($key, $value);
    }

    public function saveReceivedDate(string $requirement, mixed $value): void
    {
        $this->saveDate($requirement, 'received_on', $value);
    }

    public function saveIssuedDate(string $requirement, mixed $value): void
    {
        $this->saveDate($requirement, 'issued_on', $value);
    }

    /**
     * Whether a statement carries a tick on LTC Form No. 2.
     */
    public function isTicked(MarpoCertificationItem $item): bool
    {
        return $this->marpoCheckFor($item) !== null;
    }

    /**
     * Tick or untick one certification statement, saving it as it happens.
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

        $existing = $this->marpoCheckFor($case);

        if ($existing !== null) {
            $existing->delete();
            $this->application->load('marpoChecks');
            $this->syncMarpoRemarks();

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
        $this->syncMarpoRemarks();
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

    /**
     * Undo the issuance when it was recorded against the wrong application.
     */
    public function reopen(): void
    {
        if ($this->application->stage !== ClearanceStage::Certified) {
            return;
        }

        $this->application->update([
            'stage' => ClearanceStage::Receiving,
            'certified_on' => null,
        ]);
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
     * Whether the chosen instrument leaves nobody on the transferring side.
     */
    #[Computed]
    public function instrumentHasNoTransferor(): bool
    {
        return $this->instrumentCase?->hasNoTransferor() ?? false;
    }

    /**
     * Whether the chosen instrument accepts only one transferee.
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
     * Load the form with what is currently on file.
     */
    public function startEdit(): void
    {
        $this->transferors = $this->application->transferorNames() ?: [''];
        $this->transferees = $this->application->transfereeNames() ?: [''];
        $this->instrument = $this->application->instrument?->value ?? '';
        $this->title_number = $this->application->title_number ?? '';
        $this->tax_declaration_number = $this->application->tax_declaration_number ?? '';
        $this->survey_number = $this->application->survey_number ?? '';
        $this->lot_number = $this->application->lot_number ?? '';
        $this->location = $this->application->location ?? '';
        $this->area_hectares = $this->application->formattedArea();
        $this->filed_on = $this->application->filed_on->toDateString();
        $this->resetValidation();
    }

    /**
     * Save the corrected details. The checklist is not touched by an edit.
     */
    public function saveEdit(): void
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

        $this->application->update([
            'instrument' => $validated['instrument'],
            'transferors' => ClearanceApplication::cleanNames($validated['transferors'] ?? []),
            'transferees' => ClearanceApplication::cleanNames($validated['transferees']),
            'title_number' => $this->nullWhenBlank($validated['title_number'] ?? null),
            'tax_declaration_number' => $this->nullWhenBlank($validated['tax_declaration_number'] ?? null),
            'survey_number' => $this->nullWhenBlank($validated['survey_number'] ?? null),
            'lot_number' => $this->nullWhenBlank($validated['lot_number'] ?? null),
            'location' => $this->nullWhenBlank($validated['location'] ?? null),
            'area_hectares' => $validated['area_hectares'],
            'filed_on' => $validated['filed_on'],
        ]);

        $this->application->refresh();

        $this->dispatch('toast', message: 'Application '.$this->application->reference.' updated.');
    }

    /**
     * Remove the application together with its checklist. The rows below it
     * cascade, so nothing is left orphaned.
     */
    public function deleteApplication(): void
    {
        $reference = $this->application->reference;

        $this->application->delete();

        $this->dispatch('toast', message: 'Clearance application '.$reference.' deleted.');

        $this->redirect(route('admin.clearance.index'), navigate: true);
    }

    /**
     * The checklist split into the AO 4 blocks, in reading order.
     *
     * @return list<array{group: ClearanceRequirementGroup, requirements: list<ClearanceRequirement>}>
     */
    #[Computed]
    public function groups(): array
    {
        $groups = [];

        foreach (ClearanceRequirementGroup::cases() as $group) {
            $groups[] = [
                'group' => $group,
                'requirements' => array_values(array_filter(
                    ClearanceRequirement::cases(),
                    fn (ClearanceRequirement $requirement): bool => $requirement->group() === $group,
                )),
            ];
        }

        return $groups;
    }

    /**
     * The four statements printed on LTC Form No. 2, in the order they read.
     *
     * @return list<MarpoCertificationItem>
     */
    #[Computed]
    public function certificationItems(): array
    {
        return MarpoCertificationItem::cases();
    }

    /**
     * Where one paper stands, with "missing" when it has no row at all.
     */
    public function status(ClearanceRequirement $requirement): ClearanceRequirementStatus
    {
        return $this->checkFor($requirement)?->status ?? ClearanceRequirementStatus::Missing;
    }

    /**
     * The papers that still count towards the checklist, which is everything
     * not explicitly set aside as not applicable.
     */
    public function requiredCount(): int
    {
        return count(array_filter(
            ClearanceRequirement::cases(),
            fn (ClearanceRequirement $requirement): bool => $this->status($requirement) !== ClearanceRequirementStatus::NotApplicable,
        ));
    }

    public function receivedCount(): int
    {
        return count(array_filter(
            ClearanceRequirement::cases(),
            fn (ClearanceRequirement $requirement): bool => $this->status($requirement) === ClearanceRequirementStatus::Received,
        ));
    }

    public function outstandingCount(): int
    {
        return $this->requiredCount() - $this->receivedCount();
    }

    /**
     * How much of the required list is in, as a whole percentage.
     */
    public function percentReceived(): int
    {
        $required = $this->requiredCount();

        return $required === 0 ? 100 : (int) round($this->receivedCount() / $required * 100);
    }

    public function isComplete(): bool
    {
        return $this->outstandingCount() === 0;
    }

    /**
     * Whether a paper that goes stale was issued more than six months ago.
     */
    public function isExpired(ClearanceRequirement $requirement): bool
    {
        if (! $requirement->expiresAfterSixMonths()) {
            return false;
        }

        $issuedOn = $this->checkFor($requirement)?->issued_on?->format('Y-m-d');

        return $issuedOn !== null && $issuedOn < now()->subMonths(6)->toDateString();
    }

    public function checkFor(ClearanceRequirement $requirement): ?ClearanceRequirementCheck
    {
        return $this->application->requirements->first(
            fn (ClearanceRequirementCheck $check): bool => $check->requirement === $requirement,
        );
    }

    /**
     * Mirror the stored notes into the boxes, blank for a paper without one.
     */
    private function syncRemarks(): void
    {
        $remarks = [];

        foreach (ClearanceRequirement::cases() as $requirement) {
            $remarks[$requirement->value] = (string) ($this->checkFor($requirement)?->remark ?? '');
        }

        $this->remarks = $remarks;
    }

    /**
     * Mirror the stored instrument names into their boxes, blank when none is
     * on file.
     */
    private function syncOtherInstruments(): void
    {
        $instruments = [];

        foreach (ClearanceRequirement::cases() as $requirement) {
            $instruments[$requirement->value] = (string) ($this->checkFor($requirement)?->other_instrument ?? '');
        }

        $this->otherInstruments = $instruments;
    }

    /**
     * Mirror the notes under the certification statements, blank when none.
     */
    private function syncMarpoRemarks(): void
    {
        $remarks = [];

        foreach (MarpoCertificationItem::cases() as $item) {
            $remarks[$item->value] = (string) ($this->marpoCheckFor($item)?->remark ?? '');
        }

        $this->marpoRemarks = $remarks;
    }

    /**
     * Where one statement inside an affidavit stands, with null when nobody
     * has marked it yet.
     */
    public function statementStatus(ClearanceStatement $statement): ?ClearanceStatementStatus
    {
        return $this->statementCheckFor($statement)?->status;
    }

    private function statementCheckFor(ClearanceStatement $statement): ?ClearanceStatementCheck
    {
        return $this->application->statementChecks->first(
            fn (ClearanceStatementCheck $check): bool => $check->statement === $statement,
        );
    }

    private function marpoCheckFor(MarpoCertificationItem $item): ?ClearanceMarpoCheck
    {
        return $this->application->marpoChecks->first(
            fn (ClearanceMarpoCheck $check): bool => $check->item === $item,
        );
    }

    /**
     * Persist one date field of a paper that has already been received.
     */
    private function saveDate(string $requirement, string $column, mixed $value): void
    {
        $case = ClearanceRequirement::tryFrom($requirement);

        if ($case === null) {
            return;
        }

        $raw = is_string($value) ? trim($value) : '';
        $date = $raw === '' ? null : $this->parseDate($raw);

        if ($date === null && $raw !== '') {
            $this->addError($column.'.'.$case->value, 'Enter a real date.');

            return;
        }

        $check = $this->checkFor($case);

        if ($check === null || $check->status !== ClearanceRequirementStatus::Received) {
            return;
        }

        $stored = $column === 'received_on'
            ? $check->received_on?->format('Y-m-d')
            : $check->issued_on?->format('Y-m-d');

        if ($stored === $date) {
            return;
        }

        $check->update([$column => $date]);

        $this->application->load('requirements');
    }

    /**
     * Store one requirement note, creating a missing row for a paper that has
     * not arrived yet and removing that row again once the note is cleared.
     */
    private function saveRemark(string $requirement, mixed $value): void
    {
        $case = ClearanceRequirement::tryFrom($requirement);

        if ($case === null) {
            return;
        }

        $remark = is_string($value) ? trim($value) : '';

        if (mb_strlen($remark) > self::REMARK_MAX_LENGTH) {
            $this->addError(
                'remarks.'.$case->value,
                'The remark cannot be longer than '.self::REMARK_MAX_LENGTH.' characters.',
            );

            return;
        }

        $this->resetValidation('remarks.'.$case->value);

        $check = $this->checkFor($case);

        if ($remark === '') {
            if (
                $check !== null
                && $check->status === ClearanceRequirementStatus::Missing
                && $check->other_instrument === null
            ) {
                $check->delete();
            } elseif ($check !== null && $check->remark !== null) {
                $check->update(['remark' => null]);
            }

            $this->remarks[$case->value] = '';
            $this->application->load('requirements');

            return;
        }

        if ($check === null) {
            $this->application->requirements()->create([
                'requirement' => $case,
                'status' => ClearanceRequirementStatus::Missing,
                'remark' => $remark,
            ]);
        } elseif ($check->remark !== $remark) {
            $check->update(['remark' => $remark]);
        }

        $this->remarks[$case->value] = $remark;
        $this->application->load('requirements');
    }

    /**
     * Store the basis under one certification statement, or clear it again
     * when the box is emptied.
     */
    private function saveMarpoRemark(string $item, mixed $value): void
    {
        $case = MarpoCertificationItem::tryFrom($item);

        if ($case === null) {
            return;
        }

        $remark = is_string($value) ? trim($value) : '';

        if (mb_strlen($remark) > self::REMARK_MAX_LENGTH) {
            $this->addError(
                'marpoRemarks.'.$case->value,
                'The remark cannot be longer than '.self::REMARK_MAX_LENGTH.' characters.',
            );

            return;
        }

        $this->resetValidation('marpoRemarks.'.$case->value);

        $check = $this->marpoCheckFor($case);

        // A note explains a tick, so there is nowhere to keep one until the
        // statement itself is ticked.
        if ($check === null) {
            $this->marpoRemarks[$case->value] = '';

            return;
        }

        if ($check->remark !== ($remark === '' ? null : $remark)) {
            $check->update(['remark' => $remark === '' ? null : $remark]);
        }

        $this->marpoRemarks[$case->value] = $remark;
        $this->application->load('marpoChecks');
    }

    /**
     * Store the instrument typed for a paper, creating a missing row for a
     * paper that has not arrived yet and removing that row again once the name
     * is cleared.
     */
    private function saveOtherInstrument(string $requirement, mixed $value): void
    {
        $case = ClearanceRequirement::tryFrom($requirement);

        if ($case !== ClearanceRequirement::NotarizedDeed) {
            return;
        }

        $instrument = is_string($value) ? trim($value) : '';

        if (mb_strlen($instrument) > self::OTHER_INSTRUMENT_MAX_LENGTH) {
            $this->addError(
                'otherInstruments.'.$case->value,
                'The instrument cannot be longer than '.self::OTHER_INSTRUMENT_MAX_LENGTH.' characters.',
            );

            return;
        }

        $this->resetValidation('otherInstruments.'.$case->value);

        $check = $this->checkFor($case);

        if ($instrument === '') {
            if (
                $check !== null
                && $check->status === ClearanceRequirementStatus::Missing
                && $check->remark === null
            ) {
                $check->delete();
            } elseif ($check !== null && $check->other_instrument !== null) {
                $check->update(['other_instrument' => null]);
            }

            $this->otherInstruments[$case->value] = '';
            $this->application->load('requirements');

            return;
        }

        if ($check === null) {
            $this->application->requirements()->create([
                'requirement' => $case,
                'status' => ClearanceRequirementStatus::Missing,
                'other_instrument' => $instrument,
            ]);
        } elseif ($check->other_instrument !== $instrument) {
            $check->update(['other_instrument' => $instrument]);
        }

        $this->otherInstruments[$case->value] = $instrument;
        $this->application->load('requirements');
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
};
?>

<div class="px-4 py-10 sm:px-6 lg:px-8" x-data="{ tab: 'form-1' }">
    <nav class="text-sm print:hidden">
        <a
            href="{{ route('admin.clearance.index') }}"
            wire:navigate
            class="font-medium text-brand-600 hover:underline dark:text-brand-300"
        >
            &larr; All applications
        </a>
    </nav>

    <header class="mt-4 sm:flex sm:items-end sm:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                    {{ $application->reference }}
                </h1>

                <span class="inline-flex rounded-md bg-brand-50 px-2 py-1 text-xs font-medium text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">
                    {{ $application->stage->label() }}
                </span>
            </div>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-300">
                {{ $application->partiesLine() }}
                &middot; {{ $application->title_number ?? 'Untitled' }}
                &middot; {{ $application->formattedArea() }} ha
                &middot; filed {{ $application->filed_on->toFormattedDateString() }}
            </p>

            @if (($landNumbers = $application->landNumbers()) !== null)
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-300">
                    {{ $landNumbers }}
                </p>
            @endif

            @if ($application->certified_on !== null)
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-300">
                    LTC Form No. 2 issued {{ $application->certified_on->toFormattedDateString() }}.
                </p>
            @endif
        </div>

        <div class="mt-4 flex flex-wrap gap-3 sm:mt-0">
            <button
                type="button"
                x-on:click="$dispatch('modal-open', 'application-delete')"
                class="inline-flex items-center rounded-lg border border-red-300 bg-white px-4 py-2 text-sm font-medium text-red-700 shadow-xs hover:bg-red-50 dark:border-red-500/40 dark:bg-white/5 dark:text-red-300 dark:hover:bg-red-500/10"
            >
                Delete
            </button>
        </div>
    </header>

    {{-- The two forms are the whole page: one tab per form, in the order they are worked. --}}
    <div class="mt-8 border-b border-gray-200 dark:border-gray-800">
        <div role="tablist" aria-label="LTC forms" class="flex gap-1 overflow-x-auto">
            <button
                type="button"
                role="tab"
                id="ltc-form-1-tab"
                aria-controls="ltc-form-1-panel"
                x-on:click="tab = 'form-1'"
                :aria-selected="tab === 'form-1'"
                :class="tab === 'form-1'
                    ? 'border-brand-600 text-brand-700 dark:border-brand-400 dark:text-brand-300'
                    : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white'"
                class="-mb-px flex shrink-0 items-center gap-3 border-b-2 px-4 py-3 text-left text-sm font-medium transition-colors"
            >
                <span
                    :class="tab === 'form-1' ? 'bg-brand-600 text-white' : 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300'"
                    class="flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                >
                    1
                </span>

                <span>
                    <span class="block">LTC Form No. 1</span>
                    <span class="block text-xs font-normal text-gray-500 dark:text-gray-400">Application and requirements</span>
                </span>

                <span @class([
                    'ml-1 rounded-md px-2 py-0.5 text-xs font-medium',
                    'bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300' => $this->isComplete(),
                    'bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-200' => ! $this->isComplete(),
                ])>
                    {{ $this->isComplete() ? 'Complete' : $this->receivedCount().'/'.$this->requiredCount() }}
                </span>
            </button>

            <button
                type="button"
                role="tab"
                id="ltc-form-2-tab"
                aria-controls="ltc-form-2-panel"
                x-on:click="tab = 'form-2'"
                :aria-selected="tab === 'form-2'"
                :class="tab === 'form-2'
                    ? 'border-brand-600 text-brand-700 dark:border-brand-400 dark:text-brand-300'
                    : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white'"
                class="-mb-px flex shrink-0 items-center gap-3 border-b-2 px-4 py-3 text-left text-sm font-medium transition-colors"
            >
                <span
                    :class="tab === 'form-2' ? 'bg-brand-600 text-white' : 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300'"
                    class="flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                >
                    2
                </span>

                <span>
                    <span class="block">LTC Form No. 2</span>
                    <span class="block text-xs font-normal text-gray-500 dark:text-gray-400">MARPO Certification</span>
                </span>

                <span @class([
                    'ml-1 rounded-md px-2 py-0.5 text-xs font-medium',
                    'bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300' => $application->stage === ClearanceStage::Certified,
                    'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300' => $application->stage !== ClearanceStage::Certified,
                ])>
                    {{ $application->stage === ClearanceStage::Certified ? 'Issued' : 'Pending' }}
                </span>
            </button>
        </div>
    </div>

    {{-- Form 1: the application and the papers. A working form, never printed. --}}
    <div
        x-show="tab === 'form-1'"
        role="tabpanel"
        id="ltc-form-1-panel"
        aria-labelledby="ltc-form-1-tab"
        class="mt-6"
    >
        <div class="rounded-2xl border border-gray-200 bg-white px-5 py-5 shadow-sm sm:px-6 dark:border-gray-800 dark:bg-gray-900">
            <div class="sm:flex sm:items-start sm:justify-between sm:gap-6">
                <div>
                    <p class="text-xs font-medium tracking-wide text-brand-600 uppercase dark:text-brand-300">
                        LTC Form No. 1
                    </p>

                    <h2 class="mt-1 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">
                        Application for Land Transfer Clearance
                    </h2>

                    <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-300">
                        The working form. It is not printed once completed — it is only the basis for the
                        issuance of LTC Form No. 2.
                    </p>
                </div>

                <p class="mt-3 shrink-0 rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600 sm:mt-0 dark:bg-white/5 dark:text-gray-300">
                    {{ $application->reference }}
                </p>
            </div>
        </div>

        <x-panel class="mt-6" title="Applicant and landholding" description="The parties, the parcel and the date the application was filed — the same record the application was opened with. A correction made here is what LTC Form No. 2 certifies and prints.">
            <form wire:submit="saveEdit" class="space-y-5">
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

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-form.field label="Lot no." name="lot_number">
                        <x-form.input name="lot_number" autocomplete="off" placeholder="e.g. 1234" />
                    </x-form.field>

                    <x-form.field label="Location" name="location">
                        <x-form.input name="location" autocomplete="off" placeholder="e.g. Barangay Nueva Visaya, Maco" />
                    </x-form.field>
                </div>

                <x-form.date-picker
                    name="filed_on"
                    label="Filed on"
                    required
                    :months="$this->monthOptions"
                    :min-year="$this->dateYearRange[0]"
                    :max-year="$this->dateYearRange[1]"
                />

                <div class="flex justify-end pt-1">
                    <button
                        type="submit"
                        class="inline-flex items-center rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-500"
                    >
                        Save Form No. 1
                    </button>
                </div>
            </form>
        </x-panel>

        <x-panel
            class="mt-6"
            title="Documentary requirements"
            description="The papers the client submits under A.O. No. 04, s. 2021. A tick is saved as it is made, and a remark when its box loses focus."
        >
            <div class="flex items-baseline justify-between gap-4">
                <p class="text-sm font-medium text-gray-900 dark:text-white">
                    {{ $this->receivedCount() }} of {{ $this->requiredCount() }} required papers received
                </p>

                <p class="text-sm tabular-nums text-gray-500 dark:text-gray-400">
                    {{ $this->percentReceived() }}%
                </p>
            </div>

            <div
                role="progressbar"
                aria-label="Requirements received"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="{{ $this->percentReceived() }}"
                class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-800"
            >
                <div
                    class="h-full rounded-full bg-brand-600 transition-[width] duration-300 dark:bg-brand-500"
                    style="width: {{ $this->percentReceived() }}%"
                ></div>
            </div>

            @if ($this->isComplete())
                <p class="mt-4 rounded-lg bg-brand-50 px-3 py-2 text-sm font-medium text-brand-800 dark:bg-brand-500/10 dark:text-brand-300">
                    The folder is complete. LTC Form No. 2 can be issued.
                </p>
            @else
                <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                    {{ $this->outstandingCount() }} {{ Str::plural('paper', $this->outstandingCount()) }} still outstanding.
                </p>
            @endif

            @foreach ($this->groups as $group)
                <section class="mt-6" wire:key="group-{{ $group['group']->value }}">
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                        {{ $group['group']->label() }}
                    </h3>

                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        {{ $group['group']->description() }}
                    </p>

                    <ul
                        role="list"
                        class="mt-3 divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-200 dark:divide-gray-800 dark:border-gray-800"
                    >
                        @foreach ($group['requirements'] as $requirement)
                            @php($status = $this->status($requirement))
                            <li
                                wire:key="requirement-{{ $requirement->value }}"
                                @class([
                                    'transition-colors',
                                    'bg-brand-50/60 dark:bg-brand-500/10' => $status->value === 'received',
                                    'bg-gray-50 dark:bg-gray-950/40' => $status->value === 'not_applicable',
                                ])
                            >
                                <div class="flex items-start gap-3 px-4 py-4">
                                    <input
                                        id="requirement-{{ $requirement->value }}"
                                        type="checkbox"
                                        wire:click="toggle('{{ $requirement->value }}')"
                                        @checked($status->value === 'received')
                                        @disabled($status->value === 'not_applicable')
                                        class="mt-1 size-5 shrink-0 cursor-pointer rounded accent-brand-600 disabled:cursor-not-allowed"
                                        aria-label="Mark {{ $requirement->label() }} as received"
                                    />

                                    <div class="min-w-0 flex-1">
                                        <label
                                            for="requirement-{{ $requirement->value }}"
                                            class="cursor-pointer text-sm leading-6 text-gray-700 dark:text-gray-200"
                                        >
                                            {{ $requirement->label() }}
                                        </label>

                                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                            {{ $requirement->description() }}
                                        </p>

                                        @if ($requirement->statements() !== [])
                                            <ol class="mt-2 list-decimal space-y-1.5 pl-5 text-xs text-gray-600 dark:text-gray-300">
                                                @foreach ($requirement->statements() as $statement)
                                                    @php($statementStatus = $this->statementStatus($statement))
                                                    <li>
                                                        <div class="flex items-center justify-between gap-3">
                                                            @if ($statement->isInstrument())
                                                                <label
                                                                    for="statement-{{ $statement->value }}"
                                                                    class="cursor-pointer"
                                                                >
                                                                    {{ $statement->label() }}
                                                                </label>

                                                                <input
                                                                    id="statement-{{ $statement->value }}"
                                                                    type="checkbox"
                                                                    wire:click="markStatement('{{ $statement->value }}', 'present')"
                                                                    @checked($statementStatus?->value === 'present')
                                                                    class="size-4 shrink-0 cursor-pointer rounded accent-brand-600"
                                                                    aria-label="Mark {{ $statement->label() }} as presented"
                                                                />
                                                            @else
                                                                <span>{{ $statement->label() }}</span>

                                                                <span class="flex shrink-0 items-center gap-1">
                                                                    <button
                                                                        type="button"
                                                                        wire:click="markStatement('{{ $statement->value }}', 'present')"
                                                                        @class([
                                                                            'flex size-4 items-center justify-center rounded border transition-colors',
                                                                            'border-brand-600 bg-brand-600 text-white' => $statementStatus?->value === 'present',
                                                                            'border-gray-300 bg-white text-gray-400 hover:border-brand-500 hover:text-brand-600 dark:border-gray-600 dark:bg-transparent dark:hover:border-brand-400 dark:hover:text-brand-300' => $statementStatus?->value !== 'present',
                                                                        ])
                                                                        aria-label="Mark {{ $statement->label() }} as present"
                                                                        aria-pressed="{{ $statementStatus?->value === 'present' ? 'true' : 'false' }}"
                                                                        title="Present"
                                                                    >
                                                                        <svg class="size-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="m4.5 12.75 6 6 9-13.5" />
                                                                        </svg>
                                                                    </button>

                                                                    <button
                                                                        type="button"
                                                                        wire:click="markStatement('{{ $statement->value }}', 'missing')"
                                                                        @class([
                                                                            'flex size-4 items-center justify-center rounded border transition-colors',
                                                                            'border-red-600 bg-red-600 text-white' => $statementStatus?->value === 'missing',
                                                                            'border-gray-300 bg-white text-gray-400 hover:border-red-500 hover:text-red-600 dark:border-gray-600 dark:bg-transparent dark:hover:border-red-400 dark:hover:text-red-300' => $statementStatus?->value !== 'missing',
                                                                        ])
                                                                        aria-label="Mark {{ $statement->label() }} as missing"
                                                                        aria-pressed="{{ $statementStatus?->value === 'missing' ? 'true' : 'false' }}"
                                                                        title="Missing"
                                                                    >
                                                                        <svg class="size-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18 18 6M6 6l12 12" />
                                                                        </svg>
                                                                    </button>
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </li>
                                                @endforeach
                                            </ol>
                                        @endif

                                        @if ($requirement === ClearanceRequirement::NotarizedDeed)
                                            <div class="mt-3">
                                                <label
                                                    for="other-instrument-{{ $requirement->value }}"
                                                    class="block text-xs font-medium text-gray-600 dark:text-gray-300"
                                                >
                                                    Other instrument presented
                                                </label>

                                                <input
                                                    id="other-instrument-{{ $requirement->value }}"
                                                    type="text"
                                                    maxlength="{{ $this->otherInstrumentMaxLength }}"
                                                    wire:model.live.blur="otherInstruments.{{ $requirement->value }}"
                                                    placeholder="Type the instrument if it is not in the list above."
                                                    @error('otherInstruments.'.$requirement->value) aria-invalid="true" @enderror
                                                    class="mt-1 block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm text-gray-900 shadow-xs ring-1 ring-gray-300 ring-inset placeholder:text-gray-400 focus:ring-2 focus:ring-brand-600 focus:ring-inset dark:bg-white/5 dark:text-white dark:ring-gray-700 dark:placeholder:text-gray-300 dark:focus:ring-brand-500"
                                                />

                                                @error('otherInstruments.'.$requirement->value)
                                                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                                                @enderror
                                            </div>
                                        @endif

                                        @if ($status->value === 'received')
                                            <div class="mt-3 flex flex-wrap items-start gap-x-4 gap-y-3">
                                                <div class="min-w-56 flex-1">
                                                    <x-form.date-picker
                                                        name="received-on-{{ $requirement->value }}"
                                                        label="Received on"
                                                        :value="$this->checkFor($requirement)?->received_on?->format('Y-m-d')"
                                                        save="saveReceivedDate"
                                                        :args="[$requirement->value]"
                                                        :error-keys="['received_on.'.$requirement->value]"
                                                        :months="$this->monthOptions"
                                                        :min-year="$this->dateYearRange[0]"
                                                        :max-year="$this->dateYearRange[1]"
                                                    />
                                                </div>

                                                @if ($requirement->expiresAfterSixMonths())
                                                    <div class="min-w-56 flex-1">
                                                        <x-form.date-picker
                                                            name="issued-on-{{ $requirement->value }}"
                                                            label="Issued on"
                                                            :value="$this->checkFor($requirement)?->issued_on?->format('Y-m-d')"
                                                            save="saveIssuedDate"
                                                            :args="[$requirement->value]"
                                                            :error-keys="['issued_on.'.$requirement->value]"
                                                            :months="$this->monthOptions"
                                                            :min-year="$this->dateYearRange[0]"
                                                            :max-year="$this->dateYearRange[1]"
                                                        />

                                                        @if ($this->isExpired($requirement))
                                                            <p class="mt-1 text-xs font-medium text-red-600 dark:text-red-400">
                                                                Older than six months — ask for a fresh copy.
                                                            </p>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>
                                        @endif

                                        <div class="mt-3">
                                            <label
                                                for="remark-{{ $requirement->value }}"
                                                class="block text-xs font-medium text-gray-600 dark:text-gray-300"
                                            >
                                                Remark
                                            </label>

                                            <textarea
                                                id="remark-{{ $requirement->value }}"
                                                rows="2"
                                                maxlength="{{ $this->remarkMaxLength }}"
                                                wire:model.live.blur="remarks.{{ $requirement->value }}"
                                                placeholder="Notes on this paper - what was submitted or what is still missing."
                                                @error('remarks.'.$requirement->value) aria-invalid="true" @enderror
                                                class="scroll-hover mt-1 block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm text-gray-900 shadow-xs ring-1 ring-gray-300 ring-inset placeholder:text-gray-400 focus:ring-2 focus:ring-brand-600 focus:ring-inset dark:bg-white/5 dark:text-white dark:ring-gray-700 dark:placeholder:text-gray-300 dark:focus:ring-brand-500"
                                            ></textarea>

                                            @error('remarks.'.$requirement->value)
                                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 flex-col items-end gap-2">
                                        @if ($status->value === 'received')
                                            <span class="rounded-md bg-brand-50 px-2 py-1 text-xs font-medium text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">
                                                Received
                                            </span>
                                        @elseif ($status->value === 'not_applicable')
                                            <span class="rounded-md bg-gray-200 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                                N/A
                                            </span>
                                        @endif

                                        @if ($requirement->isConditional())
                                            <button
                                                type="button"
                                                wire:click="toggleNotApplicable('{{ $requirement->value }}')"
                                                class="text-xs font-medium text-gray-500 hover:text-gray-900 hover:underline dark:text-gray-400 dark:hover:text-white"
                                            >
                                                {{ $status->value === 'not_applicable' ? 'Undo N/A' : 'Not applicable' }}
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </x-panel>
    </div>

    {{-- Form 2: the MARPO certification, filled here and printed from its own sheet. --}}
    <div
        x-show="tab === 'form-2'"
        x-cloak
        role="tabpanel"
        id="ltc-form-2-panel"
        aria-labelledby="ltc-form-2-tab"
        class="mt-6"
    >
        <div class="rounded-2xl border border-gray-200 bg-white px-5 py-5 shadow-sm sm:px-6 dark:border-gray-800 dark:bg-gray-900">
            <div class="sm:flex sm:items-start sm:justify-between sm:gap-6">
                <div>
                    <p class="text-xs font-medium tracking-wide text-brand-600 uppercase dark:text-brand-300">
                        LTC Form No. 2
                    </p>

                    <h2 class="mt-1 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">
                        MARPO Certification
                    </h2>

                    <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-300">
                        Tick the statements the office’s records and field investigation support, note the basis for
                        each, then print the form once it is issued.
                    </p>

                    @if ($application->stage === ClearanceStage::Certified)
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-300">
                            Issued {{ $application->certified_on?->toFormattedDateString() }}.
                        </p>
                    @elseif (! $this->isComplete())
                        <p class="mt-2 text-sm text-amber-700 dark:text-amber-300">
                            Some requirements are still outstanding. The form can be filled in, but not issued yet.
                        </p>
                    @endif
                </div>

                <div class="mt-4 flex flex-wrap gap-3 sm:mt-0 sm:shrink-0">
                    <a
                        href="{{ route('admin.clearance.certificate', $application) }}"
                        class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10"
                    >
                        Print LTC Form No. 2
                    </a>

                    @if ($application->stage === ClearanceStage::Certified)
                        <button
                            type="button"
                            wire:click="reopen"
                            class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10"
                        >
                            Back to receiving
                        </button>
                    @else
                        <button
                            type="button"
                            wire:click="issue"
                            class="inline-flex items-center rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-500"
                        >
                            Issue LTC Form No. 2
                        </button>
                    @endif
                </div>
            </div>
        </div>

        <x-panel
            class="mt-6"
            title="Landholding certified"
            description="Carried over from the application and LTC Form No. 1 — one record, so the same parcel is certified here. Correct a value in either place and it follows."
        >
            <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Transferors</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-white">{{ $application->transferorsLabel() }}</dd>
                </div>

                <div>
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Transferees</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-white">{{ $application->transfereesLabel() }}</dd>
                </div>

                <div>
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">TCT / OCT No.</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-white">{{ $application->title_number ?? '—' }}</dd>
                </div>

                <div>
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Tax Declaration No.</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-white">{{ $application->tax_declaration_number ?? '—' }}</dd>
                </div>

                <div>
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Approved Survey Plan No.</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-white">{{ $application->survey_number ?? '—' }}</dd>
                </div>

                <div>
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Lot No.</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-white">{{ $application->lot_number ?? '—' }}</dd>
                </div>

                <div>
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Area (hectares)</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-white">{{ $application->formattedArea() }}</dd>
                </div>

                <div>
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Location</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-white">{{ $application->location ?? '—' }}</dd>
                </div>

                <div>
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">Instrument</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-white">{{ $application->instrument?->label() ?? '—' }}</dd>
                </div>
            </dl>

            @if (blank($application->title_number) || blank($application->survey_number) || blank($application->lot_number) || blank($application->tax_declaration_number) || blank($application->location))
                <p class="mt-4 flex flex-wrap items-baseline gap-x-2 text-sm text-amber-700 dark:text-amber-300">
                    <span>Some landholding details are still blank. Fill them in on LTC Form No. 1 so nothing prints as a dash.</span>

                    <button
                        type="button"
                        x-on:click="tab = 'form-1'"
                        class="font-semibold underline underline-offset-2 hover:no-underline"
                    >
                        Go to LTC Form No. 1
                    </button>
                </p>
            @endif
        </x-panel>

        <x-panel
            class="mt-6"
            title="Certification statements"
            description="The four findings printed on the certification. Each tick is saved as it is made; the remarks explain it."
        >
            <ol class="space-y-5">
                @foreach ($this->certificationItems as $item)
                    @php($ticked = $this->isTicked($item))
                    <li wire:key="marpo-item-{{ $item->value }}" class="flex items-start gap-3">
                        <input
                            id="marpo-item-{{ $item->value }}"
                            type="checkbox"
                            wire:click="toggleItem('{{ $item->value }}')"
                            @checked($ticked)
                            class="mt-1 size-5 shrink-0 cursor-pointer rounded accent-brand-600"
                            aria-label="Mark statement {{ $loop->iteration }} as true"
                        />

                        <div class="min-w-0 flex-1">
                            <label
                                for="marpo-item-{{ $item->value }}"
                                class="cursor-pointer text-sm leading-6 text-gray-700 dark:text-gray-200"
                            >
                                {{ $item->label() }}
                            </label>

                            <div class="mt-2">
                                <label
                                    for="marpo-remark-{{ $item->value }}"
                                    class="block text-xs font-medium text-gray-600 dark:text-gray-300"
                                >
                                    Remarks
                                </label>

                                <textarea
                                    id="marpo-remark-{{ $item->value }}"
                                    rows="2"
                                    maxlength="{{ $this->remarkMaxLength }}"
                                    wire:model.live.blur="marpoRemarks.{{ $item->value }}"
                                    @disabled(! $ticked)
                                    placeholder="The records and field investigation behind this finding."
                                    @error('marpoRemarks.'.$item->value) aria-invalid="true" @enderror
                                    class="scroll-hover mt-1 block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm text-gray-900 shadow-xs ring-1 ring-gray-300 ring-inset placeholder:text-gray-400 focus:ring-2 focus:ring-brand-600 focus:ring-inset disabled:cursor-not-allowed disabled:bg-gray-50 disabled:text-gray-500 dark:bg-white/5 dark:text-white dark:ring-gray-700 dark:placeholder:text-gray-300 dark:focus:ring-brand-500 dark:disabled:bg-white/5 dark:disabled:text-gray-400"
                                ></textarea>

                                @error('marpoRemarks.'.$item->value)
                                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>

            <p class="mt-6 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600 dark:bg-white/5 dark:text-gray-300">
                Issued this {{ $this->issueDay() }} day of {{ $this->issueDate()->format('F') }},
                {{ $this->issueDate()->year }} at the DAR Municipal Office of Mabini, Davao de Oro Province.
            </p>
        </x-panel>
    </div>

    <x-modal
        id="application-delete"
        title="Delete application"
        description="The application, its requirements and its certification are removed. This cannot be undone."
    >
        <p class="text-sm text-gray-600 dark:text-gray-300">
            Delete <span class="font-semibold text-gray-900 dark:text-white">{{ $application->reference }}</span>
            for {{ $application->partiesLine() }}?
        </p>

        <x-slot:footer>
            <button
                type="button"
                x-on:click="$refs.dialog.close()"
                class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10"
            >
                Cancel
            </button>

            <button
                type="button"
                wire:click="deleteApplication"
                class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-500"
            >
                Delete application
            </button>
        </x-slot:footer>
    </x-modal>
</div>
