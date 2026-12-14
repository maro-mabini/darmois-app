<?php

namespace Database\Factories;

use App\Enums\ClearanceStage;
use App\Enums\ClearanceStatement;
use App\Models\ClearanceApplication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClearanceApplication>
 */
class ClearanceApplicationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'LTC-'.now()->year.'-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'transferor_name' => fake()->name(),
            'transferee_name' => fake()->name(),
            'instrument' => ClearanceStatement::DeedAbsoluteSale,
            'title_number' => 'OCT-'.fake()->numerify('####-####'),
            'tax_declaration_number' => 'TD-'.fake()->numerify('####-#####'),
            'survey_number' => 'PSD-'.fake()->numerify('######'),
            'lot_number' => (string) fake()->numberBetween(1, 500),
            'location' => 'Barangay '.fake()->lastName(),
            'area_hectares' => fake()->randomFloat(4, 0.1, 4.9),
            'stage' => ClearanceStage::Receiving,
            'filed_on' => now()->toDateString(),
        ];
    }
}
