<?php

namespace Database\Factories;

use App\Enums\CreativeStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\Creative> */
class CreativeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => 'بوست '.fake()->word(),
            'design_link' => 'https://www.figma.com/design/x',
            'caption' => 'كابشن تجريبي',
            'status' => CreativeStatus::Draft,
        ];
    }
}
