<?php

use App\Models\Staff;
use Livewire\Livewire;

test('lists the office personnel', function () {
    Staff::factory()->create(['name' => 'Juan Dela Cruz', 'position' => 'Land Records Officer']);
    Staff::factory()->marpo()->create(['name' => 'Maria Santos']);

    $this->get(route('admin.staff.index'))
        ->assertOk()
        ->assertSee('Juan Dela Cruz')
        ->assertSee('Land Records Officer')
        ->assertSee('New staff')
        ->assertSee('<dialog', escape: false);
});

test('creates a member of staff with a name, position and designation', function () {
    Livewire::test('admin::staff.index')
        ->call('startCreate')
        ->set('name', 'Juan Dela Cruz')
        ->set('position', 'Land Records Officer')
        ->set('designation', 'Records Custodian')
        ->call('save')
        ->assertHasNoErrors();

    expect(Staff::query()->sole())
        ->name->toBe('Juan Dela Cruz')
        ->position->toBe('Land Records Officer')
        ->designation->toBe('Records Custodian');
});

test('a designation is optional', function () {
    Livewire::test('admin::staff.index')
        ->call('startCreate')
        ->set('name', 'Juan Dela Cruz')
        ->set('position', 'Land Records Officer')
        ->set('designation', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(Staff::query()->sole()->designation)->toBeNull();
});

test('requires a name and a position', function () {
    Livewire::test('admin::staff.index')
        ->call('startCreate')
        ->call('save')
        ->assertHasErrors(['name', 'position']);

    expect(Staff::query()->count())->toBe(0);
});

test('edits a member of staff', function () {
    $staff = Staff::factory()->create([
        'name' => 'Old Name',
        'position' => 'Old Position',
        'designation' => 'Old Designation',
    ]);

    Livewire::test('admin::staff.index')
        ->call('startEdit', $staff->id)
        ->assertSet('name', 'Old Name')
        ->assertSet('position', 'Old Position')
        ->assertSet('designation', 'Old Designation')
        ->set('name', 'New Name')
        ->set('position', 'New Position')
        ->set('designation', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($staff->fresh())
        ->name->toBe('New Name')
        ->position->toBe('New Position')
        ->designation->toBeNull();
});

test('deletes a member of staff', function () {
    $staff = Staff::factory()->create();

    Livewire::test('admin::staff.index')
        ->call('delete', $staff->id)
        ->assertHasNoErrors();

    expect(Staff::query()->count())->toBe(0);
});

test('offers the two titles that sign the form as suggestions', function () {
    $content = $this->get(route('admin.staff.index'))->assertOk()->getContent();

    expect($content)
        ->toContain('id="staff-titles"')
        ->toContain('value="'.Staff::MARPO.'"')
        ->toContain('value="'.Staff::OIC_MARPO.'"')
        // Both fields suggest them, since either can carry the title.
        ->and(substr_count($content, 'list="staff-titles"'))->toBe(2);
});

test('matches a title whatever its dash, spacing and case', function () {
    Staff::factory()->create([
        'name' => 'Pedro Reyes',
        'position' => '  land records officer ',
        'designation' => 'OIC–Municipal  Agrarian Reform Program Officer',
    ]);

    Staff::factory()->create([
        'name' => 'Maria Santos',
        'position' => 'MUNICIPAL AGRARIAN REFORM PROGRAM OFFICER',
        'designation' => null,
    ]);

    expect(Staff::query()->where('name', 'Pedro Reyes')->sole()->isSignatory())->toBeTrue()
        ->and(Staff::query()->where('name', 'Maria Santos')->sole()->isSignatory())->toBeTrue()
        ->and(Staff::signatory()?->name)->toBe('Pedro Reyes');
});

test('marks only the staff whose title signs LTC Form No. 2', function () {
    Staff::factory()->create(['name' => 'Juan Dela Cruz', 'position' => 'Land Records Officer']);
    Staff::factory()->marpo()->create(['name' => 'Maria Santos']);
    Staff::factory()->oicMarpo()->create(['name' => 'Pedro Reyes']);

    $content = $this->get(route('admin.staff.index'))->assertOk()->getContent();

    expect(substr_count($content, 'Signatory'))->toBe(2)
        ->and(Staff::query()->where('name', 'Juan Dela Cruz')->sole()->isSignatory())->toBeFalse();
});
