<?php

namespace Database\Factories\Members;

use App\Models\Members\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    /** @return array<model-property<Person>, mixed> */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'type' => 'member',
        ];
    }
}
