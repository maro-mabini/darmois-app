<?php

use App\Enums\ClearanceRequirement;
use App\Enums\ClearanceRequirementStatus;
use App\Enums\ClearanceStage;
use App\Enums\ClearanceStatement;
use App\Enums\ClearanceStatementStatus;
use App\Enums\MarpoCertificationItem;
use App\Models\ClearanceApplication;
use App\Models\ClearanceMarpoCheck;
use App\Models\ClearanceRequirementCheck;
use App\Models\ClearanceStatementCheck;
use Livewire\Livewire;

test('serves the clearance queue', function () {
    $this->get(route('admin.clearance.index'))->assertOk();
});

test('lists the applications on file', function () {
    $application = ClearanceApplication::factory()->create([
        'reference' => 'LTC-2026-0007',
        'transferor_name' => 'Maria Santos',
        'transferee_name' => 'Jose Rizal',
        'title_number' => 'OCT-1234',
        'area_hectares' => 2.5,
    ]);

    Livewire::test('admin::clearance.index')
        ->assertSee('LTC-2026-0007')
        ->assertSee('Maria Santos')
        ->assertSee('Jose Rizal')
        ->assertSee('OCT-1234')
        ->assertSee('2.5 ha')
        ->assertSee('0 of 10')
        ->assertSee($application->stage->label());
});

test('searches the queue by reference and party', function () {
    ClearanceApplication::factory()->create([
        'reference' => 'LTC-2026-0001',
        'transferor_name' => 'Ana Cruz',
        'transferee_name' => 'Cita Lim',
    ]);

    ClearanceApplication::factory()->create([
        'reference' => 'LTC-2026-0002',
        'transferor_name' => 'Ben Reyes',
        'transferee_name' => 'Dino Uy',
    ]);

    Livewire::test('admin::clearance.index')
        ->set('search', 'Ana Cruz')
        ->assertSee('LTC-2026-0001')
        ->assertDontSee('LTC-2026-0002');
});

test('finds an application by a co-owner who is not the first name', function () {
    ClearanceApplication::factory()->create([
        'reference' => 'LTC-2026-0011',
        'transferors' => ['Ana Cruz', 'Ben Cruz'],
        'transferees' => ['Cita Lim'],
    ]);

    Livewire::test('admin::clearance.index')
        ->set('search', 'Ben Cruz')
        ->assertSee('LTC-2026-0011');
});

test('filters the queue by stage', function () {
    ClearanceApplication::factory()->create(['reference' => 'LTC-2026-0001', 'stage' => ClearanceStage::Receiving]);
    ClearanceApplication::factory()->create(['reference' => 'LTC-2026-0002', 'stage' => ClearanceStage::Certified]);

    Livewire::test('admin::clearance.index')
        ->set('stage', ClearanceStage::Certified->value)
        ->assertSee('LTC-2026-0002')
        ->assertDontSee('LTC-2026-0001');
});

test('clear filters restores the whole queue', function () {
    ClearanceApplication::factory()->create(['reference' => 'LTC-2026-0001']);

    Livewire::test('admin::clearance.index')
        ->set('search', 'nothing matches this')
        ->assertDontSee('LTC-2026-0001')
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSee('LTC-2026-0001');
});

test('opens an application from the form and lands on its checklist', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->set('instrument', 'deed_absolute_sale')
        ->set('transferors', ['Maria Santos'])
        ->set('transferees', ['Jose Rizal'])
        ->set('title_number', 'OCT-1234')
        ->set('tax_declaration_number', 'TD-2026-00123')
        ->set('survey_number', 'PSD-987654')
        ->set('lot_number', '42')
        ->set('location', 'Barangay Nueva Visaya, Maco')
        ->set('area_hectares', '2.5')
        ->set('filed_on', '2026-11-16')
        ->call('saveApplication')
        ->assertHasNoErrors();

    $application = ClearanceApplication::query()->sole();

    expect($application->reference)->toBe('LTC-'.now()->year.'-0001')
        ->and($application->stage)->toBe(ClearanceStage::Receiving)
        ->and($application->title_number)->toBe('OCT-1234')
        ->and($application->tax_declaration_number)->toBe('TD-2026-00123')
        ->and($application->survey_number)->toBe('PSD-987654')
        ->and($application->lot_number)->toBe('42')
        ->and($application->location)->toBe('Barangay Nueva Visaya, Maco')
        ->and((float) $application->area_hectares)->toBe(2.5);

    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->set('instrument', 'deed_absolute_sale')
        ->set('transferors', ['Ana Cruz'])
        ->set('transferees', ['Ben Reyes'])
        ->set('area_hectares', '1')
        ->set('filed_on', '2026-11-16')
        ->call('saveApplication');

    $latest = ClearanceApplication::query()->orderByDesc('id')->firstOrFail();

    expect($latest->reference)->toBe('LTC-'.now()->year.'-0002')
        ->and($latest->title_number)->toBeNull()
        ->and($latest->tax_declaration_number)->toBeNull()
        ->and($latest->survey_number)->toBeNull()
        ->and($latest->lot_number)->toBeNull()
        ->and($latest->location)->toBeNull();
});

test('adds and removes party rows while opening an application', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->assertSee('Add another transferor')
        ->assertSee('Add another transferee')
        ->call('addTransferor')
        ->call('addTransferee')
        ->assertSet('transferors', ['', ''])
        ->assertSet('transferees', ['', ''])
        ->set('instrument', 'deed_absolute_sale')
        ->set('transferors', ['Ana Cruz', 'Ben Cruz'])
        ->set('transferees', ['Cita Cruz', 'Dino Cruz'])
        ->call('removeTransferor', 1)
        ->set('area_hectares', '2')
        ->set('filed_on', '2026-11-16')
        ->call('saveApplication')
        ->assertHasNoErrors();

    $application = ClearanceApplication::query()->sole();

    expect($application->transferors)->toBe(['Ana Cruz'])
        ->and($application->transferees)->toBe(['Cita Cruz', 'Dino Cruz'])
        ->and($application->transferor_name)->toBe('Ana Cruz')
        ->and($application->transferee_name)->toBe('Cita Cruz')
        ->and($application->transfereesLabel())->toBe('Cita Cruz and Dino Cruz');
});

test('keeps one blank party row when the last one is removed', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->call('removeTransferor', 0)
        ->call('removeTransferee', 0)
        ->assertSet('transferors', [''])
        ->assertSet('transferees', ['']);
});

test('lets a settlement of the estate go without a transferor and with several transferees', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->set('instrument', 'deed_extrajudicial_settlement')
        ->assertSee('Not needed for this instrument')
        ->set('transferors', [''])
        ->set('transferees', ['Ana Cruz', 'Ben Cruz'])
        ->set('area_hectares', '3')
        ->set('filed_on', '2026-11-16')
        ->call('saveApplication')
        ->assertHasNoErrors();

    $application = ClearanceApplication::query()->sole();

    expect($application->instrument)->toBe(ClearanceStatement::DeedExtrajudicialSettlement)
        ->and($application->transferors)->toBe([])
        ->and($application->transferor_name)->toBe('')
        ->and($application->transferees)->toBe(['Ana Cruz', 'Ben Cruz'])
        ->and($application->transferorsLabel())->toBe('—');
});

test('shows only the transferees when the instrument names no transferor', function () {
    $application = ClearanceApplication::factory()->create([
        'instrument' => ClearanceStatement::DeedExtrajudicialSettlement,
        'transferors' => [],
        'transferor_name' => '',
        'transferee_name' => 'Ana Cruz',
    ]);

    expect($application->fresh()->partiesLine())->toBe('Ana Cruz');

    Livewire::test('admin::clearance.index')
        ->assertSee('Ana Cruz')
        ->assertDontSee('— to');

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('Ana Cruz')
        ->assertDontSee('— to');
});

test('allows only one transferee for a self-adjudication', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->set('instrument', 'deed_self_adjudication')
        ->assertSee('A self-adjudication names one heir only.')
        ->assertDontSee('Add another transferee')
        ->set('transferees', ['Ana Cruz', 'Ben Cruz'])
        ->set('transferors', [''])
        ->set('area_hectares', '3')
        ->set('filed_on', '2026-11-16')
        ->call('saveApplication')
        ->assertHasErrors(['transferees' => 'max']);

    expect(ClearanceApplication::query()->count())->toBe(0);
});

test('trims transferee rows when a self-adjudication is chosen', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->set('transferees', ['Ana Cruz', 'Ben Cruz'])
        ->set('instrument', 'deed_self_adjudication')
        ->assertSet('transferees', ['Ana Cruz']);
});

test('keeps both sides required for a deed of sale', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->set('instrument', 'deed_absolute_sale')
        ->set('transferors', [''])
        ->set('transferees', ['Ana Cruz'])
        ->set('area_hectares', '3')
        ->set('filed_on', '2026-11-16')
        ->call('saveApplication')
        ->assertHasErrors(['transferors.0' => 'required']);

    expect(ClearanceApplication::query()->count())->toBe(0);
});

test('applies the same instrument rules on LTC Form No. 1', function () {
    $application = ClearanceApplication::factory()->create(['transferor_name' => 'Ana Cruz']);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('startEdit')
        ->set('instrument', 'deed_self_adjudication')
        ->assertSee('A self-adjudication names one heir only.')
        ->set('transferors', [''])
        ->set('transferees', ['Ben Cruz'])
        ->call('saveEdit')
        ->assertHasNoErrors();

    $application->refresh();

    expect($application->instrument)->toBe(ClearanceStatement::DeedSelfAdjudication)
        ->and($application->transferor_name)->toBe('')
        ->and($application->transferee_name)->toBe('Ben Cruz');
});

test('shows the instrument on LTC Form No. 2', function () {
    $application = ClearanceApplication::factory()->create([
        'instrument' => ClearanceStatement::DeedExtrajudicialSettlement,
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('Deed of Extrajudicial Settlement of Estate');
});

test('validates the application form', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->set('instrument', 'deed_absolute_sale')
        ->set('transferors', [''])
        ->set('transferees', [''])
        ->set('area_hectares', 'not a number')
        ->call('saveApplication')
        ->assertHasErrors([
            'transferors.0' => 'required',
            'transferees.0' => 'required',
            'area_hectares' => 'numeric',
        ]);

    expect(ClearanceApplication::query()->count())->toBe(0);
});

test('requires an instrument when opening an application', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->set('transferors', ['Ana Cruz'])
        ->set('transferees', ['Ben Cruz'])
        ->set('area_hectares', '1')
        ->set('filed_on', '2026-11-16')
        ->call('saveApplication')
        ->assertHasErrors(['instrument' => 'required']);

    expect(ClearanceApplication::query()->count())->toBe(0);
});

/*
 * A re-render arrives as a morph of the whole component, and a dialog's `open`
 * attribute only ever exists on the client. Without wire:ignore.self the morph
 * strips it, so a refused submit closed the form and its errors went unseen.
 */
test('keeps the new application dialog out of the morph so a refused submit stays visible', function () {
    Livewire::test('admin::clearance.index')
        ->call('startCreate')
        ->call('saveApplication')
        ->assertHasErrors(['transferors.0' => 'required'])
        ->assertSeeHtml('wire:ignore.self');
});

test('serves one application with its checklist', function () {
    $application = ClearanceApplication::factory()->create([
        'reference' => 'LTC-2026-0009',
        'transferor_name' => 'Maria Santos',
        'transferee_name' => 'Jose Rizal',
    ]);

    $component = Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('LTC-2026-0009')
        ->assertSee('Maria Santos to Jose Rizal')
        ->assertSee('0 of 10 required papers received');

    foreach (ClearanceRequirement::cases() as $requirement) {
        $component->assertSee($requirement->label());
    }

    $component
        ->assertSee('Application and deed')
        ->assertSee('Affidavits')
        ->assertSee('Certifications')
        ->assertSee('Only when applicable')
        ->assertSee('10 papers still outstanding');
});

test('shows the landholding numbers captured at intake', function () {
    $application = ClearanceApplication::factory()->create([
        'tax_declaration_number' => 'TD-2026-00123',
        'survey_number' => 'PSD-987654',
        'lot_number' => '42',
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('TD No. TD-2026-00123 · Survey No. PSD-987654 · Lot No. 42');
});

test('leaves the landholding line out when no numbers were entered', function () {
    $application = ClearanceApplication::factory()->create([
        'tax_declaration_number' => null,
        'survey_number' => null,
        'lot_number' => null,
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertDontSee('TD No.');
});

test('shows the landholding numbers in the queue', function () {
    ClearanceApplication::factory()->create([
        'tax_declaration_number' => 'TD-2026-00123',
        'survey_number' => 'PSD-987654',
        'lot_number' => '42',
    ]);

    Livewire::test('admin::clearance.index')
        ->assertSee('TD No. TD-2026-00123 · Survey No. PSD-987654 · Lot No. 42');
});

test('loads the edit form with the details on file', function () {
    $application = ClearanceApplication::factory()->create([
        'transferor_name' => 'Maria Santos',
        'title_number' => 'OCT-1234',
        'tax_declaration_number' => 'TD-2026-00123',
        'survey_number' => 'PSD-987654',
        'lot_number' => '42',
        'location' => 'Barangay Nueva Visaya, Maco',
        'area_hectares' => 2.5,
        'filed_on' => '2026-11-16',
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('startEdit')
        ->assertSet('transferors', ['Maria Santos'])
        ->assertSet('title_number', 'OCT-1234')
        ->assertSet('tax_declaration_number', 'TD-2026-00123')
        ->assertSet('survey_number', 'PSD-987654')
        ->assertSet('lot_number', '42')
        ->assertSet('location', 'Barangay Nueva Visaya, Maco')
        ->assertSet('area_hectares', '2.5')
        ->assertSet('filed_on', '2026-11-16');
});

test('edits the application details', function () {
    $application = ClearanceApplication::factory()->create([
        'transferor_name' => 'Old Transferor',
        'transferee_name' => 'Old Transferee',
        'title_number' => 'OCT-0001',
        'tax_declaration_number' => 'TD-0001',
        'survey_number' => 'PSD-000001',
        'lot_number' => '1',
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('startEdit')
        ->set('instrument', 'deed_absolute_sale')
        ->set('transferors', ['Maria Santos'])
        ->set('title_number', '')
        ->set('tax_declaration_number', 'TD-2026-00123')
        ->set('survey_number', '')
        ->set('lot_number', '12-A')
        ->set('location', 'Barangay Poblacion, Maco')
        ->set('area_hectares', '3.25')
        ->set('filed_on', '2026-11-10')
        ->call('saveEdit')
        ->assertHasNoErrors()
        ->assertSee('Maria Santos');

    $application->refresh();

    expect($application->transferor_name)->toBe('Maria Santos')
        ->and($application->transferee_name)->toBe('Old Transferee')
        ->and($application->title_number)->toBeNull()
        ->and($application->tax_declaration_number)->toBe('TD-2026-00123')
        ->and($application->survey_number)->toBeNull()
        ->and($application->lot_number)->toBe('12-A')
        ->and($application->location)->toBe('Barangay Poblacion, Maco')
        ->and((float) $application->area_hectares)->toBe(3.25)
        ->and($application->filed_on->format('Y-m-d'))->toBe('2026-11-10');
});

test('validates the edit form', function () {
    $application = ClearanceApplication::factory()->create(['transferor_name' => 'Keep Me']);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('startEdit')
        ->set('transferors', [''])
        ->set('area_hectares', 'not a number')
        ->call('saveEdit')
        ->assertHasErrors([
            'transferors.0' => 'required',
            'area_hectares' => 'numeric',
        ]);

    expect($application->refresh()->transferor_name)->toBe('Keep Me');
});

test('adds a second transferor on LTC Form No. 1 and saves both', function () {
    $application = ClearanceApplication::factory()->create(['transferor_name' => 'Ana Cruz']);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('Add another transferor')
        ->call('addTransferor')
        ->assertSet('transferors', ['Ana Cruz', ''])
        ->set('instrument', 'deed_absolute_sale')
        ->set('transferors', ['Ana Cruz', 'Ben Cruz'])
        ->call('saveEdit')
        ->assertHasNoErrors();

    $application->refresh();

    expect($application->transferors)->toBe(['Ana Cruz', 'Ben Cruz'])
        ->and($application->transferor_name)->toBe('Ana Cruz')
        ->and($application->transferorsLabel())->toBe('Ana Cruz and Ben Cruz');
});

test('deletes an application together with its checklist', function () {
    $application = ClearanceApplication::factory()->create();

    $application->requirements()->create([
        'requirement' => ClearanceRequirement::TransferorAffidavit,
        'status' => ClearanceRequirementStatus::Received,
    ]);

    $application->statementChecks()->create([
        'statement' => ClearanceStatement::TransferorRetention,
        'status' => ClearanceStatementStatus::Present,
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('deleteApplication')
        ->assertRedirect(route('admin.clearance.index'));

    expect(ClearanceApplication::query()->count())->toBe(0)
        ->and(ClearanceRequirementCheck::query()->count())->toBe(0)
        ->and(ClearanceStatementCheck::query()->count())->toBe(0);
});

test('returns a 404 for an application that does not exist', function () {
    $this->get('/clearance/999999')->assertNotFound();
});

test('lists the statements each affidavit has to contain', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSeeInOrder([
            'Transferor’s affidavit',
            'Four sworn statements, filed as one notarized affidavit.',
            'Affidavit of Aggregate Landholding',
            'Affidavit of Retention',
            'Non-tenancy or tenancy with compliance with the tenant’s right of pre-emption and/or redemption',
            'No pending case before the regular courts or any other tribunal involving the land subject of the transaction, or the case has been decided with finality',
            'Transferee’s affidavit of aggregate landholding',
            'One sworn statement, signed with the spouse.',
            'Affidavit of Aggregate Landholding',
        ]);
});

test('lists the instruments a deed may be', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSeeInOrder([
            'Notarized deed or instrument to be registered',
            'Deed of Extrajudicial Settlement of Estate',
            'Deed of Absolute Sale',
            'Deed of Donation',
            'Deed of Conditional Sale',
            'Deed of Exchange',
            'Deed of Assignment',
            'Deed of Partition',
            'Deed of Quitclaim or Waiver of Rights',
            'Other instrument presented',
        ]);
});

test('ticks each instrument the client presented', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('markStatement', ClearanceStatement::DeedAbsoluteSale->value, ClearanceStatementStatus::Present->value)
        ->call('markStatement', ClearanceStatement::DeedDonation->value, ClearanceStatementStatus::Present->value);

    $checks = ClearanceStatementCheck::query()->orderBy('id')->get();

    expect($checks)->toHaveCount(2)
        ->and($checks[0]->statement)->toBe(ClearanceStatement::DeedAbsoluteSale)
        ->and($checks[0]->status)->toBe(ClearanceStatementStatus::Present)
        ->and($checks[1]->statement)->toBe(ClearanceStatement::DeedDonation)
        ->and($checks[1]->status)->toBe(ClearanceStatementStatus::Present);
});

test('saves an instrument typed when it is not in the list', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('otherInstruments.'.ClearanceRequirement::NotarizedDeed->value, '  Deed of Confirmation of Previous Sale  ')
        ->assertHasNoErrors()
        ->assertSet('otherInstruments.'.ClearanceRequirement::NotarizedDeed->value, 'Deed of Confirmation of Previous Sale')
        ->assertSeeHtml('wire:model.live.blur="otherInstruments.notarized_deed"')
        ->assertSeeHtml('maxlength="255"');

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->requirement)->toBe(ClearanceRequirement::NotarizedDeed)
        ->and($check->status)->toBe(ClearanceRequirementStatus::Missing)
        ->and($check->other_instrument)->toBe('Deed of Confirmation of Previous Sale');
});

test('clearing the typed instrument on a paper that has not arrived removes its row', function () {
    $application = ClearanceApplication::factory()->create();

    $component = Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('otherInstruments.'.ClearanceRequirement::NotarizedDeed->value, 'Deed of Confirmation');

    expect(ClearanceRequirementCheck::query()->count())->toBe(1);

    $component->set('otherInstruments.'.ClearanceRequirement::NotarizedDeed->value, '');

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('a typed instrument stays on a received paper when it is cleared', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value)
        ->set('otherInstruments.'.ClearanceRequirement::NotarizedDeed->value, 'Deed of Confirmation')
        ->set('otherInstruments.'.ClearanceRequirement::NotarizedDeed->value, '');

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->status)->toBe(ClearanceRequirementStatus::Received)
        ->and($check->other_instrument)->toBeNull();
});

test('a note and a typed instrument share the deed row', function () {
    $application = ClearanceApplication::factory()->create();

    $component = Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('remarks.'.ClearanceRequirement::NotarizedDeed->value, 'Original promised.')
        ->set('otherInstruments.'.ClearanceRequirement::NotarizedDeed->value, 'Deed of Confirmation');

    expect(ClearanceRequirementCheck::query()->count())->toBe(1);

    $component->set('remarks.'.ClearanceRequirement::NotarizedDeed->value, '');

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->remark)->toBeNull()
        ->and($check->other_instrument)->toBe('Deed of Confirmation');

    $component->set('otherInstruments.'.ClearanceRequirement::NotarizedDeed->value, '');

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('presents the assessor certifications in a transferor and a transferee section', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSeeInOrder([
            'Transferor’s assessor certification of aggregate landholding',
            'One set for the transferor, from the Municipal, City or Provincial Assessor, issued within the last six months.',
            'Municipal Assessor Certification',
            'City Assessor Certification',
            'Provincial Assessor Certification',
            'Transferee’s assessor certification of aggregate landholding',
            'One set for the transferee, from the Municipal, City or Provincial Assessor, issued within the last six months.',
            'Municipal Assessor Certification',
            'City Assessor Certification',
            'Provincial Assessor Certification',
        ]);
});

test('marks which assessor office issued each certification', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('markStatement', ClearanceStatement::TransferorMunicipalAssessorCertification->value, ClearanceStatementStatus::Present->value)
        ->call('markStatement', ClearanceStatement::TransfereeProvincialAssessorCertification->value, ClearanceStatementStatus::Present->value);

    $checks = ClearanceStatementCheck::query()->orderBy('id')->get();

    expect($checks)->toHaveCount(2)
        ->and($checks[0]->statement)->toBe(ClearanceStatement::TransferorMunicipalAssessorCertification)
        ->and($checks[0]->status)->toBe(ClearanceStatementStatus::Present)
        ->and($checks[1]->statement)->toBe(ClearanceStatement::TransfereeProvincialAssessorCertification)
        ->and($checks[1]->status)->toBe(ClearanceStatementStatus::Present);
});

test('a party’s assessor certification can be marked not applicable', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggleNotApplicable', ClearanceRequirement::TransfereeAssessorCertification->value)
        ->assertSee('0 of 9 required papers received');

    expect(ClearanceRequirementCheck::query()->sole()->status)->toBe(ClearanceRequirementStatus::NotApplicable);
});

test('tracks each affidavit statement on its own', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('markStatement', ClearanceStatement::TransferorRetention->value, ClearanceStatementStatus::Present->value)
        ->call('markStatement', ClearanceStatement::TransferorNoPendingCase->value, ClearanceStatementStatus::Missing->value)
        ->assertSeeHtml('aria-pressed="true"');

    $checks = ClearanceStatementCheck::query()->orderBy('id')->get();

    expect($checks)->toHaveCount(2)
        ->and($checks[0]->statement)->toBe(ClearanceStatement::TransferorRetention)
        ->and($checks[0]->status)->toBe(ClearanceStatementStatus::Present)
        ->and($checks[1]->statement)->toBe(ClearanceStatement::TransferorNoPendingCase)
        ->and($checks[1]->status)->toBe(ClearanceStatementStatus::Missing);
});

test('pressing the same statement box again clears its mark', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('markStatement', ClearanceStatement::TransferorRetention->value, ClearanceStatementStatus::Present->value)
        ->call('markStatement', ClearanceStatement::TransferorRetention->value, ClearanceStatementStatus::Present->value);

    expect(ClearanceStatementCheck::query()->count())->toBe(0);
});

test('switching a statement from present to missing updates its row', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('markStatement', ClearanceStatement::TransfereeAggregateLandholding->value, ClearanceStatementStatus::Present->value)
        ->call('markStatement', ClearanceStatement::TransfereeAggregateLandholding->value, ClearanceStatementStatus::Missing->value);

    $check = ClearanceStatementCheck::query()->sole();

    expect($check->status)->toBe(ClearanceStatementStatus::Missing);
});

test('ignores a statement key that is not an affidavit statement', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('markStatement', 'not_a_statement', ClearanceStatementStatus::Present->value);

    expect(ClearanceStatementCheck::query()->count())->toBe(0);
});

test('clearing the affidavit tick clears the statement marks', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggle', ClearanceRequirement::TransferorAffidavit->value)
        ->call('markStatement', ClearanceStatement::TransferorRetention->value, ClearanceStatementStatus::Present->value)
        ->call('toggle', ClearanceRequirement::TransferorAffidavit->value);

    expect(ClearanceStatementCheck::query()->count())->toBe(0);
});

test('starts with no paper received', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('0 of 10 required papers received');

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('ticking a paper stores it as received', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value)
        ->assertSee('1 of 10 required papers received');

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->requirement)->toBe(ClearanceRequirement::NotarizedDeed)
        ->and($check->status)->toBe(ClearanceRequirementStatus::Received)
        ->and($check->clearance_application_id)->toBe($application->id);
});

test('unticking a paper removes its row', function () {
    $application = ClearanceApplication::factory()->create();
    $application->requirements()->create([
        'requirement' => ClearanceRequirement::NotarizedDeed,
        'status' => ClearanceRequirementStatus::Received,
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('1 of 10 required papers received')
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value)
        ->assertSee('0 of 10 required papers received');

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('ticking the same paper twice keeps one row', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value)
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value)
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value);

    expect(ClearanceRequirementCheck::query()->count())->toBe(1);
});

test('renders the saved papers on reload', function () {
    $application = ClearanceApplication::factory()->create();
    $application->requirements()->create([
        'requirement' => ClearanceRequirement::ElectronicTitle,
        'status' => ClearanceRequirementStatus::Received,
        'received_on' => '2026-11-01',
        'issued_on' => '2026-10-20',
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('1 of 10 required papers received')
        ->assertSeeHtml("adopt('2026-11-01')")
        ->assertSeeHtml("adopt('2026-10-20')");
});

test('a conditional paper can be set aside as not applicable', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggleNotApplicable', ClearanceRequirement::TaxDeclaration->value)
        ->assertSee('0 of 9 required papers received');

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->requirement)->toBe(ClearanceRequirement::TaxDeclaration)
        ->and($check->status)->toBe(ClearanceRequirementStatus::NotApplicable);
});

test('a mandatory paper cannot be set aside', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggleNotApplicable', ClearanceRequirement::NotarizedDeed->value);

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('the folder reads as complete when every required paper is in', function () {
    $application = ClearanceApplication::factory()->create();

    foreach (ClearanceRequirement::cases() as $requirement) {
        $application->requirements()->create([
            'requirement' => $requirement,
            'status' => ClearanceRequirementStatus::Received,
        ]);
    }

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('10 of 10 required papers received')
        ->assertSee('The folder is complete');
});

test('saves the dates of a paper', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggle', ClearanceRequirement::ElectronicTitle->value)
        ->call('saveReceivedDate', ClearanceRequirement::ElectronicTitle->value, '2026-11-02')
        ->call('saveIssuedDate', ClearanceRequirement::ElectronicTitle->value, '2026-10-20');

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->received_on?->format('Y-m-d'))->toBe('2026-11-02')
        ->and($check->issued_on?->format('Y-m-d'))->toBe('2026-10-20');
});

test('refuses a date that is not real', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value)
        ->call('saveReceivedDate', ClearanceRequirement::NotarizedDeed->value, '2026-02-31')
        ->assertHasErrors(['received_on.'.ClearanceRequirement::NotarizedDeed->value]);

    expect(ClearanceRequirementCheck::query()->sole()->received_on)->toBeNull();
});

test('ignores a date for a paper that is not in the folder', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('saveReceivedDate', ClearanceRequirement::NotarizedDeed->value, '2026-11-02');

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('flags a title issued more than six months ago', function () {
    $application = ClearanceApplication::factory()->create();
    $application->requirements()->create([
        'requirement' => ClearanceRequirement::ElectronicTitle,
        'status' => ClearanceRequirementStatus::Received,
        'issued_on' => now()->subMonths(7)->toDateString(),
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('Older than six months');
});

test('does not flag a title issued within six months', function () {
    $application = ClearanceApplication::factory()->create();
    $application->requirements()->create([
        'requirement' => ClearanceRequirement::ElectronicTitle,
        'status' => ClearanceRequirementStatus::Received,
        'issued_on' => now()->subMonths(2)->toDateString(),
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertDontSee('Older than six months');
});

test('links to LTC Form No. 2 from the application', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('Issue LTC Form No. 2')
        ->assertSeeHtml('href="'.route('admin.clearance.certificate', $application).'"')
        // The form opens in this tab, so printing never leaves a spare one behind.
        ->assertDontSeeHtml('target="_blank"');
});

test('offers the issued form again from a certified application', function () {
    $application = ClearanceApplication::factory()->create([
        'stage' => ClearanceStage::Certified,
        'certified_on' => now()->toDateString(),
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('LTC Form No. 2')
        ->assertSeeHtml('href="'.route('admin.clearance.certificate', $application).'"');
});

test('reopening clears the issued certification', function () {
    $application = ClearanceApplication::factory()->create([
        'stage' => ClearanceStage::Certified,
        'certified_on' => now()->toDateString(),
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('reopen');

    expect($application->refresh()->stage)->toBe(ClearanceStage::Receiving)
        ->and($application->certified_on)->toBeNull();
});

test('ignores a key that is not a requirement', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggle', 'not_a_requirement');

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('saves a remark against a paper that has not arrived', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('remarks.'.ClearanceRequirement::TaxDeclaration->value, '  Client to submit after the holidays.  ')
        ->assertHasNoErrors();

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->requirement)->toBe(ClearanceRequirement::TaxDeclaration)
        ->and($check->status)->toBe(ClearanceRequirementStatus::Missing)
        ->and($check->remark)->toBe('Client to submit after the holidays.');
});

test('renders a saved remark in its box', function () {
    $application = ClearanceApplication::factory()->create();
    $application->requirements()->create([
        'requirement' => ClearanceRequirement::ElectronicTitle,
        'status' => ClearanceRequirementStatus::Received,
        'remark' => 'Fresh copy received from the Registry of Deeds.',
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSet('remarks.'.ClearanceRequirement::ElectronicTitle->value, 'Fresh copy received from the Registry of Deeds.')
        ->assertSeeHtml('wire:model.live.blur="remarks.electronic_title"')
        ->assertSeeHtml('maxlength="1000"');
});

test('clearing the remark on a paper that has not arrived removes its row', function () {
    $application = ClearanceApplication::factory()->create();

    $component = Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('remarks.'.ClearanceRequirement::NotarizedDeed->value, 'Promised next week.');

    expect(ClearanceRequirementCheck::query()->count())->toBe(1);

    $component
        ->set('remarks.'.ClearanceRequirement::NotarizedDeed->value, '')
        ->assertSet('remarks.'.ClearanceRequirement::NotarizedDeed->value, '');

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('clearing the remark on a received paper keeps its row', function () {
    $application = ClearanceApplication::factory()->create();
    $application->requirements()->create([
        'requirement' => ClearanceRequirement::NotarizedDeed,
        'status' => ClearanceRequirementStatus::Received,
        'remark' => 'Photocopy only.',
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('remarks.'.ClearanceRequirement::NotarizedDeed->value, '');

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->status)->toBe(ClearanceRequirementStatus::Received)
        ->and($check->remark)->toBeNull();
});

test('keeps the remark when the paper arrives', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('remarks.'.ClearanceRequirement::NotarizedDeed->value, 'Original promised, photocopy on file.')
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value);

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->status)->toBe(ClearanceRequirementStatus::Received)
        ->and($check->remark)->toBe('Original promised, photocopy on file.');
});

test('a note can sit on a paper set aside as not applicable', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('remarks.'.ClearanceRequirement::TaxDeclaration->value, 'The land is titled, so no declaration applies.')
        ->call('toggleNotApplicable', ClearanceRequirement::TaxDeclaration->value)
        ->assertSet('remarks.'.ClearanceRequirement::TaxDeclaration->value, 'The land is titled, so no declaration applies.');

    $check = ClearanceRequirementCheck::query()->sole();

    expect($check->status)->toBe(ClearanceRequirementStatus::NotApplicable)
        ->and($check->remark)->toBe('The land is titled, so no declaration applies.');
});

test('refuses a remark longer than the box allows', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('remarks.'.ClearanceRequirement::NotarizedDeed->value, str_repeat('a', 1001))
        ->assertHasErrors('remarks.'.ClearanceRequirement::NotarizedDeed->value);

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('removing the tick drops the remark with the row', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value)
        ->set('remarks.'.ClearanceRequirement::NotarizedDeed->value, 'Photocopy only.')
        ->call('toggle', ClearanceRequirement::NotarizedDeed->value)
        ->assertSet('remarks.'.ClearanceRequirement::NotarizedDeed->value, '');

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('ignores a remark key that is not a requirement', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('remarks.not_a_requirement', 'Nothing to store.');

    expect(ClearanceRequirementCheck::query()->count())->toBe(0);
});

test('presents LTC forms 1 and 2 as the two tabs of an application', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSeeInOrder([
            'LTC Form No. 1',
            'Application and requirements',
            'LTC Form No. 2',
            'MARPO Certification',
        ])
        ->assertSee('Application for Land Transfer Clearance')
        ->assertSee('it is only the basis for the')
        ->assertSee('Save Form No. 1');
});

test('fills LTC Form No. 2 with the landholding filed on LTC Form No. 1', function () {
    $application = ClearanceApplication::factory()->create([
        'transferor_name' => 'Juan Dela Cruz',
        'transferee_name' => 'Maria Dela Cruz',
        'title_number' => 'OCT-1234',
        'tax_declaration_number' => 'TD-2026-00123',
        'survey_number' => 'PSD-987654',
        'lot_number' => '42',
        'location' => 'Barangay Nueva Visaya, Maco',
        'area_hectares' => '2.5',
    ]);

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->assertSee('Landholding certified')
        ->assertSeeInOrder([
            'Juan Dela Cruz',
            'OCT-1234',
            'TD-2026-00123',
            'PSD-987654',
            '42',
            'Barangay Nueva Visaya, Maco',
        ])
        ->assertSee('Approved Survey Plan No.')
        ->assertSee('Tax Declaration No.')
        ->assertDontSee('Some landholding details are still blank.');
});

test('ticks a certification statement on the application page', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggleItem', MarpoCertificationItem::NoTenants->value);

    $check = ClearanceMarpoCheck::query()->sole();

    expect($check->application->is($application))->toBeTrue()
        ->and($check->item)->toBe(MarpoCertificationItem::NoTenants);
});

test('keeps the two tenant statements on the application page exclusive', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggleItem', MarpoCertificationItem::TenantsPresent->value)
        ->call('toggleItem', MarpoCertificationItem::NoTenants->value);

    expect(ClearanceMarpoCheck::query()->sole()->item)->toBe(MarpoCertificationItem::NoTenants);
});

test('saves a remark under a certification statement that is ticked', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggleItem', MarpoCertificationItem::NoTenants->value)
        ->set('marpoRemarks.'.MarpoCertificationItem::NoTenants->value, '  Verified with the barangay.  ')
        ->assertHasNoErrors()
        ->assertSet('marpoRemarks.'.MarpoCertificationItem::NoTenants->value, 'Verified with the barangay.');

    expect(ClearanceMarpoCheck::query()->sole()->remark)->toBe('Verified with the barangay.');
});

test('drops a remark typed for a statement that is not ticked', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->set('marpoRemarks.'.MarpoCertificationItem::NoTenants->value, 'No tick yet.')
        ->assertSet('marpoRemarks.'.MarpoCertificationItem::NoTenants->value, '');

    expect(ClearanceMarpoCheck::query()->count())->toBe(0);
});

test('removing the certification tick removes its remark', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggleItem', MarpoCertificationItem::NoTenants->value)
        ->set('marpoRemarks.'.MarpoCertificationItem::NoTenants->value, 'Verified with the barangay.')
        ->call('toggleItem', MarpoCertificationItem::NoTenants->value)
        ->assertSet('marpoRemarks.'.MarpoCertificationItem::NoTenants->value, '');

    expect(ClearanceMarpoCheck::query()->count())->toBe(0);
});

test('refuses a certification remark longer than the box allows', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('toggleItem', MarpoCertificationItem::NoTenants->value)
        ->set('marpoRemarks.'.MarpoCertificationItem::NoTenants->value, str_repeat('a', 1001))
        ->assertHasErrors('marpoRemarks.'.MarpoCertificationItem::NoTenants->value);

    expect(ClearanceMarpoCheck::query()->sole()->remark)->toBeNull();
});

test('refuses to issue LTC Form No. 2 from the application page while papers are outstanding', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('issue')
        ->assertDispatched('toast');

    expect($application->refresh()->stage)->toBe(ClearanceStage::Receiving)
        ->and($application->certified_on)->toBeNull();
});

test('issues LTC Form No. 2 from the application page once the folder is complete', function () {
    $application = ClearanceApplication::factory()->create();

    foreach (ClearanceRequirement::cases() as $requirement) {
        $application->requirements()->create([
            'requirement' => $requirement,
            'status' => ClearanceRequirementStatus::Received,
        ]);
    }

    Livewire::test('admin::clearance.show', ['application' => $application])
        ->call('issue')
        ->assertSee('Issued');

    $application->refresh();

    expect($application->stage)->toBe(ClearanceStage::Certified)
        ->and($application->certified_on?->format('Y-m-d'))->toBe(now()->toDateString());
});
