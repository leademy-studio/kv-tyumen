<?php
// Run once from the October root after indexing the new blueprint.
// docker compose exec -T --user www-data app php < scripts/seed-design-project.php
use Illuminate\Support\Facades\DB;
use Tailor\Models\GlobalRecord;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo DB::transaction(function () {
    // Read the stored JSON even when the old form no longer declares the dp_ fields.
    $services = GlobalRecord::inGlobal('Site\\Services')->lockForUpdate()->first();
    $page = GlobalRecord::findForGlobal('Site\\DesignProject');
    if ($page->content) {
        return "Already initialized\n";
    }

    $values = [];
    foreach ($page->getBlueprintDefinition()->fields as $key => $field) {
        $value = ($services->content[$key] ?? null) ?: ($field['default'] ?? null);
        if ($value !== null) {
            $values[$key] = $value;
            $page->$key = $value;
        }
    }
    $page->save();

    $saved = GlobalRecord::inGlobal('Site\\DesignProject')->firstOrFail();
    foreach ($values as $key => $value) {
        if ($saved->$key !== $value) {
            throw new RuntimeException("Failed to migrate $key");
        }
    }
    return "Initialized Site\\DesignProject (" . count($values) . " fields)\n";
});
