<?php

use App\Models\Staff;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    /**
     * The staff member being edited, or null when the form is creating one.
     */
    public ?int $editing = null;

    public string $name = '';

    public string $position = '';

    public string $designation = '';

    /**
     * The office personnel, alphabetical.
     *
     * @return LengthAwarePaginator<int, Staff>
     */
    #[Computed]
    public function staff(): LengthAwarePaginator
    {
        return Staff::query()
            ->orderBy('name')
            ->paginate(15);
    }

    /**
     * Reset the form so it is ready to record a member of staff.
     */
    public function startCreate(): void
    {
        $this->editing = null;
        $this->name = '';
        $this->position = '';
        $this->designation = '';
        $this->resetValidation();
    }

    /**
     * Load a staff member into the form.
     */
    public function startEdit(int $staff): void
    {
        $model = Staff::query()->findOrFail($staff);

        $this->editing = $model->id;
        $this->name = $model->name;
        $this->position = $model->position;
        $this->designation = (string) $model->designation;
        $this->resetValidation();
    }

    /**
     * Create or update the staff member behind the form.
     */
    public function save(): void
    {
        try {
            $validated = $this->validate();
        } catch (ValidationException $exception) {
            $this->dispatch('modal-open', 'staff-form');

            throw $exception;
        }

        $creating = $this->editing === null;

        $staff = $creating
            ? new Staff
            : Staff::query()->findOrFail($this->editing);

        $staff->name = $validated['name'];
        $staff->position = $validated['position'];
        $staff->designation = $validated['designation'] !== '' ? $validated['designation'] : null;
        $staff->save();

        $this->startCreate();

        $this->dispatch('modal-saved', 'staff-form');
        $this->dispatch('toast', message: $creating ? 'Staff member created.' : 'Staff member updated.');
    }

    /**
     * Remove a member of staff from the roster.
     */
    public function delete(int $staffId): void
    {
        $model = Staff::query()->findOrFail($staffId);
        $model->delete();

        // The list has changed, so anything read before the delete is stale.
        unset($this->staff);

        $staffList = $this->staff;

        // Deleting the last row of a page would leave the list pointing at a
        // page that no longer exists, showing nothing while staff sit on the
        // page before it.
        if ($staffList->isEmpty() && $staffList->currentPage() > 1) {
            $this->setPage($staffList->lastPage());
            unset($this->staff);
        }

        $this->dispatch('modal-saved', 'staff-delete');
        $this->dispatch('toast', message: "Staff member “{$model->name}” deleted.");
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'position' => ['required', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
        ];
    }
};
?>

<div class="px-4 py-10 sm:px-6 lg:px-8">
    <a
        href="{{ route('admin.settings.index') }}"
        wire:navigate
        class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-brand-600 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:text-brand-300"
    >
        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
        </svg>
        Back to Settings
    </a>

    <header class="sm:flex sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                Staff
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-300">
                The personnel of this office, and who signs LTC Form No. 2.
            </p>
        </div>

        <button
            type="button"
            x-on:click="$wire.startCreate().then(() => $dispatch('modal-open', 'staff-form'))"
            class="mt-4 inline-flex items-center rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-500 sm:mt-0"
        >
            New staff
        </button>
    </header>

    <div class="scroll-hover mt-8 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-800">
            <thead class="bg-gray-50 dark:bg-gray-950">
                <tr>
                    <th scope="col" class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-300">Name</th>
                    <th scope="col" class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-300">Position</th>
                    <th scope="col" class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-300">Designation</th>
                    <th scope="col" class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-300">LTC Form No. 2</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium text-gray-500 dark:text-gray-300">
                        <span class="sr-only">Actions</span>
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                @forelse ($this->staff as $member)
                    <tr wire:key="staff-{{ $member->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-950">
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">
                            {{ $member->name }}
                        </td>
                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                            {{ $member->position }}
                        </td>
                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                            {{ $member->designation ?? '—' }}
                        </td>
                        <td class="px-4 py-3">
                            @if ($member->isSignatory())
                                <span class="inline-flex items-center rounded-md bg-brand-50 px-2 py-1 text-xs font-medium text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">
                                    Signatory
                                </span>
                            @else
                                <span class="text-gray-400 dark:text-gray-500">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button
                                type="button"
                                x-on:click="$wire.startEdit({{ $member->id }}).then(() => $dispatch('modal-open', 'staff-form'))"
                                class="font-medium text-brand-600 hover:underline dark:text-brand-300"
                            >
                                Edit
                            </button>

                            <button
                                type="button"
                                data-label="{{ $member->name }}"
                                x-on:click="$dispatch('modal-open', { id: 'staff-delete', payload: { id: {{ $member->id }}, label: $el.dataset.label } })"
                                class="ml-3 font-medium text-red-600 hover:underline dark:text-red-400"
                            >
                                Delete
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-16 text-center text-gray-500 dark:text-gray-300">
                            No staff yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($this->staff->hasPages())
        <div class="mt-6">
            {{ $this->staff->links() }}
        </div>
    @endif

    <x-modal
        id="staff-form"
        :title="$this->editing === null ? 'New staff' : 'Edit staff'"
        description="The personnel of this office, and the title they hold."
    >
        <form id="staff-form-element" wire:submit="save" class="space-y-5">
            <x-form.field label="Name" name="name" required>
                <x-form.input name="name" autocomplete="off" placeholder="e.g. Juan Dela Cruz" />
            </x-form.field>

            <x-form.field label="Position" name="position" required>
                <x-form.input name="position" autocomplete="off" list="staff-titles" placeholder="e.g. Municipal Agrarian Reform Program Officer" />
            </x-form.field>

            <x-form.field
                label="Designation"
                name="designation"
                hint="A designation of “OIC - Municipal Agrarian Reform Program Officer” also signs LTC Form No. 2."
            >
                <x-form.input name="designation" autocomplete="off" list="staff-titles" placeholder="e.g. OIC - Municipal Agrarian Reform Program Officer" />
            </x-form.field>
        </form>

        {{--
            The two titles that sign LTC Form No. 2 are offered as suggestions,
            not as the only choices: a typo in either one would quietly take the
            form's signatory away, so they are one pick away in both fields.
        --}}
        <datalist id="staff-titles">
            <option value="{{ Staff::MARPO }}"></option>
            <option value="{{ Staff::OIC_MARPO }}"></option>
        </datalist>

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
                form="staff-form-element"
                class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-500"
            >
                {{ $this->editing === null ? 'Create' : 'Save changes' }}
            </button>
        </x-slot:footer>
    </x-modal>

    <x-confirm-modal
        id="staff-delete"
        title="Delete staff member?"
        message="&#8212; this cannot be undone."
        action="delete"
        confirm-label="Delete staff member"
    />
</div>
