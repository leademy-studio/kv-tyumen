<?php
// From a migrated local October installation with a backend administrator:
// KV_DESIGN_PROJECT_LOCAL_TEST=1 php /path/to/scripts/test-design-project.php
use Tailor\Classes\BlueprintIndexer;
use Tailor\Models\GlobalRecord;

if (PHP_SAPI !== 'cli' || getenv('KV_DESIGN_PROJECT_LOCAL_TEST') !== '1') {
    exit(1);
}
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment(['local', 'testing'])) {
    throw new RuntimeException('Local/test installation required');
}

DB::beginTransaction();
try {
    BackendAuth::setUser(Backend\Models\User::where('is_superuser', 1)->firstOrFail());
    $index = BlueprintIndexer::instance();
    $menu = $index->getNavigationMainMenu()['global_site_services']['sideMenu'];
    $url = $menu['global_site_design_project']['url'] ?? '';
    if (!str_ends_with($url, '/tailor/globals/site_design_project')) {
        throw new RuntimeException('Missing design project menu item under Services');
    }
    $services = GlobalRecord::findForGlobal('Site\\Services')->content;
    $controller = new Tailor\Controllers\Globals();
    $form = $controller->run('site_design_project')->getContent();
    $values = [];
    foreach ($index->findGlobalByHandle('Site\\DesignProject')->fields as $key => $field) {
        if (!str_contains($form, 'name="GlobalRecord[' . $key . ']"')) {
            throw new RuntimeException("Missing editor field $key");
        }
        $values[$key] = match ($field['type']) {
            'mediafinder' => "/test-$key.jpg",
            'richeditor' => "<strong>test-$key</strong>",
            default => "test-$key",
        };
    }

    Request::swap(Illuminate\Http\Request::create($url, 'POST', ['GlobalRecord' => $values]));
    $controller->onSave();
    $steps = GlobalRecord::findForGlobal('Site\\HowWeWork');
    $steps->hww_step1_title = 'Test step';
    $steps->save();

    Request::swap(Illuminate\Http\Request::create('http://localhost/design-project'));
    $response = (new Cms\Classes\Controller)->run('/design-project');
    $html = is_string($response) ? $response : $response->getContent();
    foreach (array_merge($values, ['Test step']) as $value) {
        if (!str_contains($html, $value)) {
            throw new RuntimeException("Not rendered on /design-project: $value");
        }
    }
    if (GlobalRecord::findForGlobal('Site\\Services')->content !== $services) {
        throw new RuntimeException('Shared services were modified');
    }
    echo "OK: menu, editor, save, page output, steps and service isolation\n";
} finally {
    DB::rollBack();
}
