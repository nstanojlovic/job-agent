<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;
use SplFileObject;

/**
 * Seeds the Companies section from the CSVs in database/seeders/data:
 * iGaming / affiliate companies, and direct WordPress / PHP employers.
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

    private const FILES = ['igaming-companies.csv', 'php-companies.csv'];

    private int $created = 0;

    private int $updated = 0;

    public function run(): void
    {
        foreach (self::FILES as $file) {
            $this->import(database_path('seeders/data/'.$file));
        }

        $this->command?->info("Companies: {$this->created} added, {$this->updated} updated.");
    }

    private function import(string $path): void
    {
        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);

        $header = null;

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

            $company->exists ? $this->updated++ : $this->created++;
            $company->save();
        }
    }
}
