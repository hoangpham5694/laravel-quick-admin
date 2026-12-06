<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

use HoangPhamDev\LaravelQuickAdmin\Services\AdminMenu;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Validation\ValidationException;

final class ImportMenuCommand extends Command
{
    protected $signature = 'lqa:import-menu
        {path? : Source JSON file (default: resources/lqa/menu.json)}
        {--force : Replace the current menu if it contains items}';

    protected $description = 'Restore the LQA menu from a JSON file';

    public function handle(AdminMenu $menu, Filesystem $files): int
    {
        $path = $this->argument('path') ?? resource_path('lqa/menu.json');

        try {
            $menu->import($files->get($path), replaceExisting: (bool) $this->option('force'));
        } catch (FileNotFoundException) {
            $this->error('Menu JSON file not found: '.$path);

            return self::FAILURE;
        } catch (ValidationException $exception) {
            $this->error($exception->validator->errors()->first());

            return self::INVALID;
        }

        $this->info('Restored the LQA menu from '.$path.'.');

        return self::SUCCESS;
    }
}
