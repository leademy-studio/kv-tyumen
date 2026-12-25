<?php
// Run once after tailor:migrate. Keep any subsequent decisions by the editor.
use App\Classes\SiteSeo;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$links = [
    'remont-kvartir-v-novostrojkah-v-tyumeni' => ['Ремонт квартир в новостройках', 10],
    'remont-odnokomnatnoy-kvartiry' => ['Ремонт однокомнатной квартиры', 20],
    'remont-dvukhkomnatnoy-kvartiry' => ['Ремонт двухкомнатной квартиры', 30],
];

$updated = DB::transaction(function () use ($links) {
    $pages = SiteSeo::publishedEntries('Site\\RepairPage')
        ->whereIn('slug', array_keys($links))->lockForUpdate()->get();
    $count = 0;
    foreach ($pages as $page) {
        [$title, $order] = $links[$page->slug];
        $count += DB::table($page->getTable())->where('id', $page->id)
            ->whereNull('show_in_footer')->whereNull('footer_title')->whereNull('footer_order')
            ->update(['show_in_footer' => true, 'footer_title' => $title, 'footer_order' => $order]);
    }
    return $count;
});
echo "Initialized footer links: $updated\n";
