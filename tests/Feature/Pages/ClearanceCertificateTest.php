<?php

use App\Enums\ClearanceRequirement;
use App\Enums\ClearanceRequirementStatus;
use App\Enums\ClearanceStage;
use App\Enums\MarpoCertificationItem;
use App\Models\ClearanceApplication;
use App\Models\ClearanceMarpoCheck;
use Livewire\Livewire;

test('serves LTC Form No. 2', function () {
    $application = ClearanceApplication::factory()->create();

    $this->get(route('admin.clearance.certificate', $application))->assertOk();
});

test('fills the form from the application', function () {
    $application = ClearanceApplication::factory()->create([
        'transferor_name' => 'Maria Santos',
        'title_number' => 'TCT T-213232',
        'lot_number' => '1234',
        'survey_number' => 'PSD-987654',
        'location' => 'Barangay Nueva Visaya, Maco',
        'tax_declaration_number' => 'TD-2026-00123',
        'area_hectares' => 3.25,
    ]);

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->assertSee('MARPO CERTIFICATION')
        ->assertSeeInOrder([
            'registered in the name of',
            'Maria Santos',
            'TCT/OCT No.',
            'TCT T-213232',
            'Lot No.',
            '1234',
            'Approved Survey Plan No.',
            'PSD-987654',
            'an area of',
            '3.25',
            'located at',
            'Barangay Nueva Visaya, Maco',
            'Tax Declaration (TD) No.',
            'TD-2026-00123',
        ])
        ->assertSee('Municipal Agrarian Reform Program Officer')
        ->assertSee('Copy Distribution:');
});

test('prints the four statements of the certification', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->assertSeeInOrder([
            'There are agricultural tenants/leaseholders, farmworker, actual tillers, and other workers directly tilling on the subject land.',
            'There are no agricultural tenants/leaseholders, actual tillers, and other workers directly tilling on the subject land.',
            'There are no erected/ongoing construction of buildings or non-agricultural related development/activities',
            'There are no conflict of claims involving the subject land by and between the families or third person claimant.',
        ]);
});

test('ticks a statement and saves it', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->call('toggleItem', MarpoCertificationItem::NoTenants->value);

    $check = ClearanceMarpoCheck::query()->sole();

    expect($check->application->is($application))->toBeTrue()
        ->and($check->item)->toBe(MarpoCertificationItem::NoTenants);
});

test('unticks a statement and removes its row', function () {
    $application = ClearanceApplication::factory()->create();

    $component = Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->call('toggleItem', MarpoCertificationItem::NoIllegalConversion->value);

    expect(ClearanceMarpoCheck::query()->count())->toBe(1);

    $component->call('toggleItem', MarpoCertificationItem::NoIllegalConversion->value);

    expect(ClearanceMarpoCheck::query()->count())->toBe(0);
});

test('keeps the two tenant statements exclusive', function () {
    $application = ClearanceApplication::factory()->create();

    $component = Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->call('toggleItem', MarpoCertificationItem::TenantsPresent->value)
        ->call('toggleItem', MarpoCertificationItem::NoTenants->value);

    expect(ClearanceMarpoCheck::query()->sole()->item)->toBe(MarpoCertificationItem::NoTenants);

    $component->call('toggleItem', MarpoCertificationItem::TenantsPresent->value);

    expect(ClearanceMarpoCheck::query()->sole()->item)->toBe(MarpoCertificationItem::TenantsPresent);
});

test('leaves the independent statements alone when one is ticked', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->call('toggleItem', MarpoCertificationItem::NoIllegalConversion->value)
        ->call('toggleItem', MarpoCertificationItem::NoConflictingClaims->value);

    expect(ClearanceMarpoCheck::query()->count())->toBe(2);
});

test('ignores an item that is not on the form', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->call('toggleItem', 'not_a_statement');

    expect(ClearanceMarpoCheck::query()->count())->toBe(0);
});

test('refuses to issue while papers are outstanding', function () {
    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->call('issue')
        ->assertDispatched('toast');

    expect($application->refresh()->stage)->toBe(ClearanceStage::Receiving)
        ->and($application->certified_on)->toBeNull();
});

test('issues the form once the folder is complete', function () {
    $application = ClearanceApplication::factory()->create();

    foreach (ClearanceRequirement::cases() as $requirement) {
        $application->requirements()->create([
            'requirement' => $requirement,
            'status' => ClearanceRequirementStatus::Received,
        ]);
    }

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->assertSee('Issue LTC Form No. 2')
        ->call('issue')
        ->assertDontSee('Issue LTC Form No. 2');

    $application->refresh();

    expect($application->stage)->toBe(ClearanceStage::Certified)
        ->and($application->certified_on?->format('Y-m-d'))->toBe(now()->toDateString());
});

test('counts a paper set aside as not applicable as satisfied', function () {
    $application = ClearanceApplication::factory()->create();

    foreach (ClearanceRequirement::cases() as $requirement) {
        $application->requirements()->create([
            'requirement' => $requirement,
            'status' => $requirement === ClearanceRequirement::TaxDeclaration
                ? ClearanceRequirementStatus::NotApplicable
                : ClearanceRequirementStatus::Received,
        ]);
    }

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->call('issue');

    expect($application->refresh()->stage)->toBe(ClearanceStage::Certified);
});

test('dates the form with the day it is prepared', function () {
    $this->travelTo('2026-11-18 09:00:00');

    $application = ClearanceApplication::factory()->create();

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->assertSeeInOrder(['Issued this', '18th', 'day of', 'November', '2026']);
});

test('keeps the issued date once the form is certified', function () {
    $application = ClearanceApplication::factory()->create([
        'stage' => ClearanceStage::Certified,
        'certified_on' => '2026-03-02',
    ]);

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->assertSeeInOrder(['Issued this', '2nd', 'day of', 'March', '2026'])
        ->assertDontSee('Issue LTC Form No. 2');
});

test('prints the remark noted under a statement', function () {
    $application = ClearanceApplication::factory()->create();

    $application->marpoChecks()->create([
        'item' => MarpoCertificationItem::NoTenants,
        'remark' => 'Verified with the barangay captain.',
    ]);

    Livewire::test('admin::clearance.certificate', ['application' => $application])
        ->assertSee('Remarks: Verified with the barangay captain.');
});

test('deletes the ticks with the application', function () {
    $application = ClearanceApplication::factory()->create();

    $application->marpoChecks()->create(['item' => MarpoCertificationItem::NoTenants]);

    $application->delete();

    expect(ClearanceMarpoCheck::query()->count())->toBe(0);
});
