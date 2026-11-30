<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;
use SplFileObject;

/**
 * Seeds the Companies section from database/seeders/data/igaming-companies.csv.
 *
 * Safe to run again after the CSV grows: companies are matched by name,
 * new ones are added, and existing ones only get fields that are still
 * empty. Anything I've edited in the dashboard, and all outreach fields,
 * stay as they are.
 *
 *   php artisan db:seed --class=CompanySeeder
 */
class CompanySeeder extends Seeder
{
    /** CSV columns that map to company attributes. */
    private const COLUMNS = [
        'type', 'headquarters', 'remote_policy', 'website', 'careers_url',
        'careers_board', 'careers_board_slug', 'about',
    ];

    public function run(): void
    {
        $file = new SplFileObject(database_path('seeders/data/igaming-companies.csv'));
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);

        $header = null;
        $created = 0;
        $updated = 0;

        foreach ($file as $row) {
            if ($header === null) {
                $header = $row;

                continue;
            }

            $data = array_combine($header, array_pad($row, count($header), ''));
            $company = Company::firstOrNew(['name' => trim($data['name'])]);

            foreach (self::COLUMNS as $column) {
                $value = trim((string) ($data[$column] ?? ''));

                if ($value !== '' && blank($company->getRawOriginal($column))) {
                    $company->{$column} = $value;
                }
            }

            if ($company->exists && ! $company->isDirty()) {
                continue;
            }

            $company->exists ? $updated++ : $created++;
            $company->save();
        }

        $this->command?->info("Companies: {$created} added, {$updated} updated.");
    }
}
