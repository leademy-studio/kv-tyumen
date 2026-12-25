<?php
// From a migrated local October installation with a backend administrator:
// KV_DESIGN_PROJECT_LOCAL_TEST=1 php /path/to/scripts/test-design-project.php
use Tailor\Classes\BlueprintIndexer;
use Tailor\Models\EntryRecord;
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

function renderDesignProject()
{
    Request::swap(Illuminate\Http\Request::create('http://localhost/design-project'));
    $response = (new Cms\Classes\Controller)->run('/design-project');
    return is_string($response) ? $response : $response->getContent();
}

function designProjectCases($html)
{
    preg_match_all('~href="[^"]*/portfolio/dp-test-([^"]+)"~', $html, $matches);
    return $matches[1];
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
    $ids = [];
    foreach (['other', 'design', 'unselected', 'disabled', 'future', 'expired'] as $order => $slug) {
        $case = EntryRecord::inSection('Site\\CaseStudy');
        $case->title = 'DP test ' . $slug;
        $case->slug = 'dp-test-' . $slug;
        $case->service_type = $slug === 'other' ? 'package-repair' : 'design-project';
        $case->main_image = $case->banner_image = '/test.jpg';
        $case->sort_order = $order + 1;
        $case->is_enabled = $slug !== 'disabled';
        $case->published_at = $slug === 'future' ? now()->addDay() : now()->subDays(2);
        $case->expired_at = $slug === 'expired' ? now()->subDay() : null;
        $case->setDraftPublish();
        $case->save();
        $ids[$slug] = $case->id;
    }
    $controller = new Tailor\Controllers\Globals();
    $form = $controller->run('site_design_project')->getContent();
    $values = [];
    $page = GlobalRecord::findForGlobal('Site\\DesignProject');
    foreach ($page->getFieldsetDefinition()->getAllFields() as $key => $field) {
        if ($field->type === 'section') {
            continue;
        }
        if (!str_contains($form, 'name="GlobalRecord[' . $key . ']"')) {
            throw new RuntimeException("Missing editor field $key");
        }
        if ($key === 'dp_portfolio_order') {
            continue;
        }
        if ($key === 'dp_portfolio_cases') {
            if (!str_contains($form, 'DP test other') || !str_contains($form, 'DP test design')) {
                throw new RuntimeException('Missing cases in the selection list');
            }
            continue;
        }
        $values[$key] = match ($field->type) {
            'mediafinder' => "/test-$key.jpg",
            'richeditor' => "<strong>test-$key</strong>",
            default => "test-$key",
        };
    }

    $save = function ($cases, $order = []) use ($controller, $url, $values) {
        Request::swap(Illuminate\Http\Request::create($url, 'POST', [
            'GlobalRecord' => $values + [
                'dp_portfolio_cases' => $cases,
                'dp_portfolio_order' => implode(',', $order),
            ],
        ]));
        $controller->onSave();
    };
    $save([$ids['design'], $ids['other'], $ids['disabled'], $ids['future'], $ids['expired']]);
    $html = renderDesignProject();
    if (designProjectCases($html) !== ['other', 'design']) {
        throw new RuntimeException('Only the selected public cases should render in portfolio order');
    }
    foreach ($values as $value) {
        if (!str_contains($html, $value)) {
            throw new RuntimeException("Not rendered on /design-project: $value");
        }
    }
    if (substr_count($html, 'test-hww_button') !== 2 || !str_contains($html, 'test-hww_step7_title')) {
        throw new RuntimeException('Missing step or mobile/desktop button');
    }
    $selected = [$ids['other'], $ids['design'], $ids['disabled']];
    $order = [$ids['disabled'], $ids['design'], $ids['other']];
    $save($selected, $order);
    $fresh = GlobalRecord::findForGlobal('Site\\DesignProject');
    if ($fresh->dp_portfolio_order !== implode(',', $order)
        || designProjectCases(renderDesignProject()) !== ['design', 'other']) {
        throw new RuntimeException('Page-specific order was not saved or applied');
    }
    $save($selected, [$ids['unselected'], $ids['other']]);
    if (designProjectCases(renderDesignProject()) !== ['other', 'design']) {
        throw new RuntimeException('Stale IDs must be ignored and unranked cases appended');
    }
    $save([$ids['disabled']]);
    if (str_contains(renderDesignProject(), 'class="portfolio-grid-wrapper"')) {
        throw new RuntimeException('Hidden selection must not trigger the default portfolio');
    }
    $save('');
    if (designProjectCases(renderDesignProject()) !== ['design', 'unselected']) {
        throw new RuntimeException('Clearing the selection should restore published design cases');
    }
    if (GlobalRecord::findForGlobal('Site\\Services')->content !== $services) {
        throw new RuntimeException('Shared services were modified');
    }
    echo "OK: menu, editor, save, page output, steps, selected/default cases and service isolation\n";
} finally {
    DB::rollBack();
}
