<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

use HoangPhamDev\LaravelQuickAdmin\Services\AdminMenu;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

final class ExportMenuCommand extends Command
{
    protected $signature = 'lqa:export-menu
        {path? : Destination JSON file (default: resources/lqa/menu.json)}';

    protected $description = 'Export the LQA menu to a JSON file';

    public function handle(AdminMenu $menu, Filesystem $files): int
    {
        $path = $this->argument('path') ?? resource_path('lqa/menu.json');
        $document = $menu->export();
        $json = json_encode($document, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $files->ensureDirectoryExists(dirname($path));
        $files->replace($path, $json.PHP_EOL);
        $this->info(sprintf('Exported %d menu item(s) to %s.', count($document['items']), $path));

        return self::SUCCESS;
    }
}
