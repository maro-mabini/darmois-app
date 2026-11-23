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
use Database\Seeders\ClearanceSeeder;

test('it seeds applications with their requirements and remarks', function () {
    $this->seed(ClearanceSeeder::class);

    expect(ClearanceApplication::query()->count())->toBe(3)
        ->and(ClearanceRequirementCheck::query()->count())->toBe(17)
        ->and(ClearanceRequirementCheck::query()->whereNotNull('remark')->count())->toBe(14);

    $certified = ClearanceApplication::query()->where('reference', 'LTC-2026-0001')->sole();

    expect($certified->stage)->toBe(ClearanceStage::Certified)
        ->and($certified->certified_on?->format('Y-m-d'))->toBe('2026-11-10')
        ->and($certified->location)->toBe('Barangay Nueva Visaya, Maco');
});

test('it seeds the statements ticked on LTC Form No. 2', function () {
    $this->seed(ClearanceSeeder::class);

    $checks = ClearanceMarpoCheck::query()->orderBy('id')->get();

    expect($checks)->toHaveCount(3)
        ->and($checks->pluck('item')->all())->toBe([
            MarpoCertificationItem::NoTenants,
            MarpoCertificationItem::NoIllegalConversion,
            MarpoCertificationItem::NoConflictingClaims,
        ]);
});

test('it seeds the marks inside the papers', function () {
    $this->seed(ClearanceSeeder::class);

    $checks = ClearanceStatementCheck::query()->orderBy('id')->get();

    expect($checks)->toHaveCount(3)
        ->and($checks[0]->statement)->toBe(ClearanceStatement::DeedAbsoluteSale)
        ->and($checks[0]->status)->toBe(ClearanceStatementStatus::Present)
        ->and($checks[1]->statement)->toBe(ClearanceStatement::TransferorMunicipalAssessorCertification)
        ->and($checks[1]->status)->toBe(ClearanceStatementStatus::Present)
        ->and($checks[2]->statement)->toBe(ClearanceStatement::TransfereeMunicipalAssessorCertification)
        ->and($checks[2]->status)->toBe(ClearanceStatementStatus::Present);
});

test('it seeds an instrument that is not one of the listed deeds', function () {
    $this->seed(ClearanceSeeder::class);

    $check = ClearanceRequirementCheck::query()
        ->where('requirement', ClearanceRequirement::NotarizedDeed)
        ->whereNotNull('other_instrument')
        ->sole();

    expect($check->other_instrument)->toBe('Deed of Extrajudicial Settlement with Sale');
});

test('it keeps a remark on a paper that has not arrived', function () {
    $this->seed(ClearanceSeeder::class);

    $check = ClearanceRequirementCheck::query()
        ->where('requirement', ClearanceRequirement::ElectronicTitle)
        ->where('status', ClearanceRequirementStatus::Missing)
        ->sole();

    expect($check->remark)->toContain('fresh certified copy');
});

test('it updates rather than duplicates on a second run', function () {
    $this->seed(ClearanceSeeder::class);

    $applications = ClearanceApplication::query()->count();
    $checks = ClearanceRequirementCheck::query()->count();
    $marpo = ClearanceMarpoCheck::query()->count();

    $this->seed(ClearanceSeeder::class);

    expect(ClearanceApplication::query()->count())->toBe($applications)
        ->and(ClearanceRequirementCheck::query()->count())->toBe($checks)
        ->and(ClearanceMarpoCheck::query()->count())->toBe($marpo);
});
