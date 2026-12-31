<?php

namespace Database\Factories;

use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Persona>
 */
class PersonaFactory extends Factory
{
    protected $model = Persona::class;

    public function definition(): array
    {
        return [
            'nombre_completo' => fake()->firstName(),
            'apellido_paterno' => fake()->lastName(),
            'apellido_materno' => fake()->lastName(),
            'ci' => fake()->unique()->numerify('########'),
            // Único de verdad: fake()->phoneNumber() colisiona y rompe el UNIQUE de personas.telefono.
            'telefono' => '+5917'.fake()->unique()->numerify('#######'),
            'genero' => fake()->randomElement(['masculino', 'femenino', 'otro']),
            'fecha_nacimiento' => fake()->date('Y-m-d', '-18 years'),
        ];
    }
}
