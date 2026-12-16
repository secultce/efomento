<?php

use App\Models\Project;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment(['local', 'testing'])) {
    throw new RuntimeException('Legal analysis test data may only be reset locally or in testing.');
}

$projects = json_decode(file_get_contents(base_path('cypress/fixtures/projects.json')), true, flags: JSON_THROW_ON_ERROR);
$registrationId = $projects['legal_analisys']['registrationId'];

if (! str_starts_with($registrationId, 'CYPRESS-')) {
    throw new RuntimeException('Expected a dedicated Cypress project.');
}

$project = Project::where('registration_id', $registrationId)->sole();
$files = $project->analysisFilesQuery()
    ->where('source', 'cypress')
    ->where('external_id', 'like', 'CYPRESS-LEGAL-FILE-%')
    ->select('id');

$project->legalAnalysis?->files()->whereIn('file_id', $files)->delete();
