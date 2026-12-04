<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

use Composer\InstalledVersions;
use HoangPhamDev\LaravelQuickAdmin\LaravelQuickAdminServiceProvider;
use HoangPhamDev\LaravelQuickAdmin\Support\FrontendPaths;
use HoangPhamDev\LaravelQuickAdmin\Support\InstallPreflight;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use JsonException;
use RuntimeException;
use stdClass;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Exception\RuntimeException as ProcessException;
use Symfony\Component\Process\Process;

class InstallCommand extends Command
{
    protected $signature = 'lqa:install
        {--dry-run : Show planned files without writing}
        {--install-dependencies : Run the host package manager after publishing}
        {--skip-npm : Leave dependency installation to the host}';

    protected $description = 'Publish the LQA configuration and Inertia source into the host';

    public function handle(Filesystem $files, FrontendPaths $frontend, InstallPreflight $preflight): int
    {
        $base = realpath(base_path());
        if ($base === false) {
            $this->error('Unable to resolve the host application directory.');
            return self::FAILURE;
        }

        $runDependencies = $this->option('install-dependencies') && !$this->option('skip-npm');

        try {
            $plan = $preflight->check($frontend);
            $writes = $this->planFiles($files, $base, $plan['package'], $plan['additions']);

            if (!$this->option('dry-run') && ($writes !== [] || $runDependencies)) {
                $this->apply($files, $base, $writes, $runDependencies ? $plan['manager'] : null);
            }
        } catch (RuntimeException | JsonException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        foreach ($plan['messages'] as $message) {
            $this->line($message);
        }

        if (!$runDependencies) {
            $this->line('Run '.$plan['manager'].' install in the host to install frontend dependencies.');
        } elseif ($this->option('dry-run')) {
            $this->line('After publishing, run '.$plan['manager'].' install with lifecycle scripts disabled.');
        }
        $this->line('Run '.$plan['manager'].' run build after configuring Vite.');
        $this->line('Run php artisan migrate and php artisan lqa:seed-admin when the host database is configured.');

        return self::SUCCESS;
    }

    /** @return array<string, array{original: ?string, contents: string}> */
    private function planFiles(Filesystem $files, string $base, ?string $package, array $additions): array
    {
        $writes = [];
        $manifestPath = $base.'/.lqa/scaffold.json';
        $this->assertSafeTarget($manifestPath, $base);
        $originalManifest = is_file($manifestPath) ? $files->get($manifestPath) : null;
        $manifest = $originalManifest === null
            ? ['schema_version' => 1, 'files' => []]
            : json_decode($originalManifest, true, flags: JSON_THROW_ON_ERROR);
        if (($manifest['schema_version'] ?? null) !== 1 || !is_array($manifest['files'] ?? null)) {
            throw new RuntimeException('Invalid LQA scaffold manifest. Review .lqa/scaffold.json before installing.');
        }

        $updatedManifest = $manifest;
        $version = InstalledVersions::getPrettyVersion('hoangphamdev/laravel-quick-admin') ?? 'dev';

        foreach ($this->scaffold($files) as $target => $source) {
            $this->assertSafeTarget($target, $base);
            $relative = substr($target, strlen($base) + 1);
            $contents = $files->get($source);

            if (is_file($target)) {
                $this->line('Keep '.$relative);
                if (isset($manifest['files'][$relative]) || $files->get($target) !== $contents) {
                    continue;
                }
            } else {
                $this->line('Create '.$relative);
                $writes[$target] = ['original' => null, 'contents' => $contents];
            }

            $updatedManifest['files'][$relative] = [
                'scaffold_version' => $version,
                'sha256' => hash('sha256', $contents),
            ];
        }

        if ($additions !== []) {
            $path = $base.'/package.json';
            $this->assertSafeTarget($path, $base);
            $contents = $this->mergeDependencies($package, $additions);
            $writes[$path] = ['original' => $package, 'contents' => $contents];
            $this->line(($package === null ? 'Create' : 'Update').' package.json');
            foreach ($additions as $section => $dependencies) {
                foreach ($dependencies as $dependency => $constraint) {
                    $this->line("  Add {$section}: {$dependency} ({$constraint})");
                }
            }
        }

        if ($originalManifest === null || $updatedManifest !== $manifest) {
            ksort($updatedManifest['files']);
            $updatedManifest['files'] = (object) $updatedManifest['files'];
            $writes[$manifestPath] = [
                'original' => $originalManifest,
                'contents' => $this->json($updatedManifest),
            ];
            $this->line(($originalManifest === null ? 'Create' : 'Update').' .lqa/scaffold.json');
        }

        return $writes;
    }

    private function mergeDependencies(?string $package, array $additions): string
    {
        $manifest = $package === null
            ? (object) ['private' => true, 'type' => 'module', 'scripts' => (object) ['build' => 'vite build', 'dev' => 'vite']]
            : json_decode($package, flags: JSON_THROW_ON_ERROR);

        foreach ($additions as $section => $dependencies) {
            $manifest->{$section} = (object) array_replace((array) ($manifest->{$section} ?? []), $dependencies);
        }

        return $this->json($manifest);
    }

    private function json(array|stdClass $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    private function apply(Filesystem $files, string $base, array $writes, ?string $manager): void
    {
        $lockPath = storage_path('framework/lqa-install.lock');
        $this->assertSafeTarget($lockPath, $base);
        $files->ensureDirectoryExists(dirname($lockPath));
        $lock = fopen($lockPath, 'c');

        if ($lock === false) {
            throw new RuntimeException('Unable to open the LQA installer lock.');
        }

        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another LQA install is running for this host. Retry after it finishes.');
            }

            foreach ($writes as $target => $write) {
                $this->assertSafeTarget($target, $base);
                $this->assertCurrent($files, $target, $write['original']);
            }
            foreach ($writes as $target => $write) {
                $this->publishFile($files, $target, $write['contents'], $base, $write['original']);
            }

            if ($manager !== null) {
                $this->installDependencies($manager, $base);
            }
        } finally {
            fclose($lock);
        }
    }

    private function assertCurrent(Filesystem $files, string $target, ?string $expected): void
    {
        clearstatcache(true, $target);
        $current = is_file($target) ? $files->get($target) : null;
        if ($current !== $expected) {
            throw new RuntimeException("The host file changed during install: {$target}. Run lqa:install again to replan.");
        }
    }

    private function installDependencies(string $manager, string $base): void
    {
        try {
            $flags = ['--ignore-scripts'];
            if ($manager === 'yarn') {
                $version = new Process(['yarn', '--version'], $base, timeout: 10);
                $version->mustRun();
                if (version_compare(trim($version->getOutput()), '2.0.0', '>=')) {
                    $flags = ['--mode=skip-build'];
                }
            }

            $process = new Process([$manager, 'install', ...$flags], $base, timeout: 300);
            $process->run(fn (string $type, string $output) => $this->output->write($output, false, OutputInterface::OUTPUT_RAW));
            if ($process->isSuccessful()) {
                return;
            }
        } catch (ProcessException) {
            // The scaffold is already published and the dependency step can be retried.
        }

        throw new RuntimeException("Dependency installation did not complete. Run {$manager} install in the host or rerun lqa:install --install-dependencies.");
    }

    /** @return array<string, string> */
    private function scaffold(Filesystem $files): array
    {
        $plan = [];

        foreach (['lqa-config', 'lqa-frontend'] as $tag) {
            foreach (LaravelQuickAdminServiceProvider::pathsToPublish(LaravelQuickAdminServiceProvider::class, $tag) as $source => $target) {
                if ($files->isFile($source)) {
                    $plan[$target] = $source;
                    continue;
                }

                foreach ($files->allFiles($source) as $file) {
                    $plan[$target.'/'.$file->getRelativePathname()] = $file->getPathname();
                }
            }
        }

        return $plan;
    }

    private function assertSafeTarget(string $target, string $base): void
    {
        clearstatcache(true, $target);
        if (!str_starts_with($target, $base.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException("Scaffold target is outside the host application: {$target}");
        }

        if (is_link($target) || (file_exists($target) && !is_file($target))) {
            throw new RuntimeException("Scaffold target is not a regular file: {$target}");
        }

        for ($directory = dirname($target); $directory !== $base; $directory = dirname($directory)) {
            if (is_link($directory) || (file_exists($directory) && !is_dir($directory))) {
                throw new RuntimeException("Scaffold parent is not a regular directory: {$directory}");
            }
        }
    }

    private function publishFile(Filesystem $files, string $target, string $contents, string $base, ?string $original): void
    {
        $this->assertSafeTarget($target, $base);
        $this->assertCurrent($files, $target, $original);
        $directory = dirname($target);
        $files->ensureDirectoryExists($directory);

        $temporary = tempnam($directory, '.lqa-');
        if ($temporary === false) {
            throw new RuntimeException("Unable to stage scaffold file: {$target}");
        }

        try {
            $mode = $original === null ? 0644 : (fileperms($target) & 0777);
            if ($files->put($temporary, $contents) !== strlen($contents) || !chmod($temporary, $mode)) {
                throw new RuntimeException("Unable to write scaffold file: {$target}");
            }

            $this->assertSafeTarget($target, $base);
            $this->assertCurrent($files, $target, $original);
            $published = $original === null ? @link($temporary, $target) : @rename($temporary, $target);
            if (!$published) {
                throw new RuntimeException("Unable to publish the planned file: {$target}");
            }
        } finally {
            $files->delete($temporary);
        }
    }
}
