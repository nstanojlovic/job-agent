<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Facades\File;

/**
 * Drafts a speculative application email to a company that may not have an
 * opening right now. Grounded only in the CV and what I noted about the company.
 */
class OutreachWriter
{
    public function __construct(private readonly Claude $claude) {}

    public function write(Company $company): Company
    {
        $cv = File::get(config('jobagent.cv_path'));
        $type = $company->type?->getLabel() ?? 'Unknown';

        $email = $this->claude->structured(
            model: config('jobagent.anthropic.writing_model'),
            system: <<<PROMPT
                You write short speculative application emails for a developer who contacts
                iGaming and affiliate companies directly, whether or not they have an opening.

                <cv>
                {$cv}
                </cv>

                Rules:
                - 120 to 180 words, plain text, no headings, no placeholders like [Name].
                - Greet "Hi {company} team," unless the notes name a person to address.
                - First sentence: why this company specifically, from what it does. No "I am writing to".
                - Two or three concrete things from the CV that matter to this kind of business
                  (affiliate and review sites, casino or sportsbook front ends, SEO and site speed,
                  WordPress at scale…). Only use facts from the CV. Never invent projects, numbers or skills.
                - Say plainly that you'd like to be considered for current or future developer roles,
                  and that you work remotely from Belgrade (unless the notes say otherwise).
                - Confident, friendly, no clichés ("passionate", "fast-paced", "team player").
                - End with a simple ask (a short call, or keeping the CV on file) and the candidate's
                  name. Mention that the CV is attached.
                - Subject: specific and short, e.g. "WordPress developer with iGaming affiliate experience".
                PROMPT,
            prompt: <<<PROMPT
                Write the email for this company.

                Company: {$company->name}
                Type: {$type}
                Headquarters: {$company->headquarters}
                Website: {$company->website}
                What they do: {$company->about}

                My private notes (context only, never quote them or mention pay):
                {$company->notes}
                PROMPT,
            tool: [
                'name' => 'record_email',
                'description' => 'Record the drafted email.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'subject' => ['type' => 'string'],
                        'body' => ['type' => 'string', 'description' => 'Plain text, with blank lines between paragraphs.'],
                    ],
                    'required' => ['subject', 'body'],
                ],
            ],
            maxTokens: 1200,
        );

        $company->update([
            'outreach_subject' => mb_substr(trim($email['subject'] ?? ''), 0, 255) ?: null,
            'outreach_email' => trim($email['body'] ?? '') ?: null,
        ]);

        return $company;
    }
}
