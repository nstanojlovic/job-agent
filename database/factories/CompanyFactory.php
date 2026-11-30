<?php

namespace Database\Factories;

use App\Enums\CareersBoard;
use App\Enums\CompanyType;
use App\Enums\OutreachStatus;
use App\Enums\RemotePolicy;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();
        $domain = str($name)->slug()->append('.com')->toString();

        return [
            'name' => $name,
            'type' => fake()->randomElement(CompanyType::cases()),
            'headquarters' => fake()->randomElement(['Malta', 'Gibraltar', 'Cyprus', 'Isle of Man', 'Serbia']),
            'remote_policy' => RemotePolicy::Unknown,
            'website' => "https://{$domain}",
            'careers_url' => "https://{$domain}/careers",
            'contact_email' => "careers@{$domain}",
            'outreach_status' => OutreachStatus::NotContacted,
        ];
    }

    /** Has a public job feed on the given applicant tracking system. */
    public function onBoard(CareersBoard $board, string $slug): static
    {
        return $this->state(fn () => ['careers_board' => $board, 'careers_board_slug' => $slug]);
    }

    public function emailed(): static
    {
        return $this->state(fn () => ['outreach_status' => OutreachStatus::Emailed]);
    }
}
