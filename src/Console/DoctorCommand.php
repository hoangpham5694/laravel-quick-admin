<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

use ErrorException;
use HoangPhamDev\LaravelQuickAdmin\Support\FrontendPaths;
use HoangPhamDev\LaravelQuickAdmin\Support\InstallPreflight;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\ViteException;
use Illuminate\Foundation\ViteManifestNotFoundException;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use RuntimeException;
use TypeError;

class DoctorCommand extends Command
{
    protected $signature = 'lqa:doctor';

    protected $description = 'Check the LQA configuration, frontend dependencies and production assets';

    public function handle(FrontendPaths $frontend, InstallPreflight $preflight, Filesystem $files): int
    {
        $errors = [];
        try {
            $preflight->checkBackend();
            $this->info('LQA routes and authentication guard are configured.');
        } catch (RuntimeException $exception) {
            $errors[] = $exception->getMessage();
        }

        $key = config('app.key');
        if (!is_string($key) || trim($key) === '') {
            $errors[] = 'APP_KEY is missing. Configure the application encryption key before opening the admin.';
        }

        if (!View::exists($frontend->rootView())) {
            $errors[] = 'Missing admin root view '.$frontend->rootView().'. Run php artisan lqa:install to publish the scaffold.';
        }

        foreach ([$frontend->viteEntry(), $frontend->stylesheet()] as $path) {
            if (!is_file(base_path($path))) {
                $errors[] = 'Missing scaffold file '.$path.'. Run php artisan lqa:install.';
            }
        }

        if (is_file(base_path('package.json'))) {
            try {
                $plan = $preflight->inspectFrontendDependencies();
                $missing = array_merge(...array_values($plan['additions']));
                if ($missing === []) {
                    $this->info('Frontend dependency declarations are compatible ('.$plan['manager'].').');
                } else {
                    $errors[] = 'Missing frontend dependency declarations: '.implode(', ', array_keys($missing)).'. Run php artisan lqa:install and '.$plan['manager'].' install.';
                }
            } catch (RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            }
        } else {
            $this->warn('package.json is missing. Dependency declarations could not be checked.');
        }

        if (Vite::isRunningHot()) {
            $this->warn('Vite hot file detected. This check verifies the production build on disk.');
        }

        $buildErrors = $this->checkBuild($frontend, $files);
        if ($buildErrors === []) {
            $this->info('Production Vite files exist for the admin entry and its pages.');
        }

        foreach ([...$errors, ...$buildErrors] as $error) {
            $this->error($error);
        }

        return $errors === [] && $buildErrors === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<string> */
    private function checkBuild(FrontendPaths $frontend, Filesystem $files): array
    {
        $entries = [$frontend->viteEntry()];
        $pages = $frontend->scripts().'/pages';
        if ($files->isDirectory(base_path($pages))) {
            foreach ($files->allFiles(base_path($pages)) as $page) {
                if ($page->getExtension() === 'tsx') {
                    $entries[] = $pages.'/'.$page->getRelativePathname();
                }
            }
        }

        $errors = [];
        foreach ($entries as $entry) {
            try {
                Vite::content($entry);
            } catch (ViteManifestNotFoundException) {
                return ['Production Vite manifest is missing. Run the host Vite build before deploying.'];
            } catch (ViteException $exception) {
                $errors[] = $exception->getMessage().' Run the host Vite build and deploy its assets.';
            } catch (TypeError | ErrorException) {
                return ['Production Vite manifest is invalid or points to unreadable assets. Run the host Vite build again.'];
            }
        }

        return $errors;
    }
}
