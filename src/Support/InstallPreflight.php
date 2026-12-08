<?php

namespace HoangPhamDev\LaravelQuickAdmin\Support;

use Composer\InstalledVersions;
use Composer\Semver\Intervals;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use HoangPhamDev\LaravelQuickAdmin\Http\Controllers\AdminSessionController;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use JsonException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Exception\RuntimeException as ProcessException;
use Symfony\Component\Process\Process;
use UnexpectedValueException;

final class InstallPreflight
{
    private const FRONTEND_CONSTRAINTS = [
        '@inertiajs/react' => '^3.0',
        'react' => '^19.0',
        'react-dom' => '^19.0',
        '@radix-ui/react-alert-dialog' => '^1.1',
        'react-dropzone' => '^14.0',
        'react-day-picker' => '^9.0',
        '@dnd-kit/core' => '^6.0',
        '@dnd-kit/sortable' => '^10.0',
        '@dnd-kit/utilities' => '^3.0',
        '@radix-ui/react-select' => '^2.0',
        '@radix-ui/react-dialog' => '^1.1',
        '@radix-ui/react-dropdown-menu' => '^2.1',
        'lucide-react' => '>=0.468 <2.0',
        'sonner' => '^2.0',
        '@tanstack/react-virtual' => '^3.0',
        'recharts' => '^3.0',
        'cmdk' => '^1.0',
        '@tiptap/react' => '^3.0',
        '@tiptap/starter-kit' => '^3.0',
        '@tiptap/markdown' => '^3.0',
        '@tanstack/react-table' => '^8.21',
        '@types/react' => '^19.0',
        '@types/react-dom' => '^19.0',
        '@vitejs/plugin-react' => '^4.0 || ^5.0 || ^6.0',
        '@tailwindcss/vite' => '^4.0',
        'tailwindcss' => '^4.0',
        'vite' => '^5.2 || ^6.0 || ^7.0 || ^8.0',
        'laravel-vite-plugin' => '^1.0 || ^2.0 || ^3.0',
        'typescript' => '^5.0 || ^6.0',
    ];

    private const LOCKFILES = [
        'package-lock.json' => 'npm',
        'npm-shrinkwrap.json' => 'npm',
        'pnpm-lock.yaml' => 'pnpm',
        'yarn.lock' => 'yarn',
        'bun.lock' => 'bun',
        'bun.lockb' => 'bun',
    ];

    public function __construct(private Application $app, private Router $router)
    {
    }

    /** @return array{manager: string, messages: list<string>, package: ?string, additions: array<string, array<string, string>>} */
    public function check(FrontendPaths $frontend): array
    {
        $this->checkBackend();

        ['package' => $package, 'manager' => $manager, 'additions' => $additions] = $this->inspectFrontendDependencies();
        $messages = ['Frontend package manager: '.$manager.'.'];

        $viteConfigs = array_values(array_filter(
            array_map(static fn (string $extension): string => 'vite.config.'.$extension, ['js', 'ts', 'mjs', 'mts', 'cjs', 'cts']),
            fn (string $path): bool => is_file($this->app->basePath($path)),
        ));

        $viteMessage = match (count($viteConfigs)) {
            0 => 'Set up a Vite config with '.$frontend->viteEntry().' as an input.',
            1 => 'Review '.$viteConfigs[0].' and include '.$frontend->viteEntry().' in the Vite inputs.',
            default => 'Multiple Vite config files found ('.implode(', ', $viteConfigs).'). Confirm which config the host build uses and add '.$frontend->viteEntry().'.',
        };

        $build = $this->readManifest($this->app->publicPath('build/manifest.json'));
        if (($build[$frontend->viteEntry()]['isEntry'] ?? false) === true) {
            $messages[] = 'The current Vite manifest contains the LQA entry.';
        } else {
            $messages[] = $viteMessage;
        }

        $messages[] = 'Keep the host inputs and aliases, enable React and Tailwind 4, and map @lqa to '.$frontend->scripts().' in Vite.';
        $messages[] = 'Map @lqa/* to '.$frontend->scripts().'/* in TypeScript and use @lqa aliases for the admin shadcn components.';
        $messages[] = $this->nodeMessage();

        return compact('manager', 'messages', 'package', 'additions');
    }

    /** @return array{manager: string, package: ?string, additions: array<string, array<string, string>>} */
    public function inspectFrontendDependencies(): array
    {
        $packagePath = $this->app->basePath('package.json');
        $package = is_file($packagePath) ? file_get_contents($packagePath) : null;
        if ($package === false) {
            throw new RuntimeException('Unable to read package.json.');
        }

        $manifest = $this->decodeManifest($package, $packagePath);
        $manager = $this->packageManager($manifest);
        $additions = $this->checkFrontendDependencies($manifest);
        $this->checkVitePeers(array_replace_recursive($manifest, $additions));

        return compact('manager', 'package', 'additions');
    }

    public function checkBackend(): void
    {
        if (!in_array(config('lqa.template', 'shadcn-admin'), ['default', 'shadcn-admin'], true)) {
            throw new RuntimeException('Invalid LQA template. Set LQA_TEMPLATE to default or shadcn-admin.');
        }

        if (InstalledVersions::isInstalled('hoangphamdev/simple-admin-generator')) {
            throw new RuntimeException('LQA cannot be installed in a host that uses Simple Admin Generator.');
        }

        $requirements = $this->readManifest(__DIR__.'/../../composer.json')['require'];
        $versions = [
            'php' => PHP_VERSION,
            'laravel/framework' => $this->app->version(),
            'inertiajs/inertia-laravel' => InstalledVersions::isInstalled('inertiajs/inertia-laravel')
                ? InstalledVersions::getVersion('inertiajs/inertia-laravel')
                : null,
        ];

        foreach ($versions as $dependency => $version) {
            if ($version === null || !Semver::satisfies($version, $requirements[$dependency])) {
                throw new RuntimeException('LQA requires '.$dependency.' '.$requirements[$dependency].'. Resolve the host Composer requirements before installing.');
            }
        }

        $config = $this->app['config'];
        $guard = $config->get('lqa.guard');

        if ($config->get("auth.guards.{$guard}") != ['driver' => 'session', 'provider' => 'lqa_admins']
            || $config->get('auth.providers.lqa_admins') != ['driver' => 'eloquent', 'model' => Admin::class]) {
            throw new RuntimeException('LQA authentication settings conflict with the host. Choose an unused lqa.guard and check the lqa_admins provider.');
        }

        $prefix = trim((string) $config->get('lqa.prefix'), '/');
        $routes = $this->router->getRoutes();
        $appUrl = rtrim((string) $config->get('app.url'), '/');

        foreach ([
            ['GET', '', 'lqa.dashboard', 'dashboard'],
            ['GET', 'login', 'lqa.login', 'create'],
            ['POST', 'login', 'lqa.login.store', 'store'],
            ['POST', 'logout', 'lqa.logout', 'destroy'],
        ] as [$method, $suffix, $name, $action]) {
            $uri = '/'.trim($prefix.'/'.$suffix, '/');
            $expected = AdminSessionController::class.'@'.$action;

            try {
                $match = $routes->match(Request::create($appUrl.$uri, $method));
            } catch (HttpExceptionInterface) {
                $match = null;
            }

            if ($match?->getActionName() !== $expected || $match?->getName() !== $name
                || $routes->getByName($name)?->getActionName() !== $expected) {
                throw new RuntimeException("LQA route {$method} {$uri} ({$name}) is missing or conflicts with a host route. Check the route names and lqa.prefix, then rebuild the route cache if it is enabled.");
            }
        }
    }

    private function readManifest(string $path): array
    {
        $contents = is_file($path) ? file_get_contents($path) : null;

        return $this->decodeManifest($contents === false ? '' : $contents, $path);
    }

    private function decodeManifest(?string $contents, string $path): array
    {
        if ($contents === null) {
            return [];
        }

        try {
            $manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

            if (is_array($manifest) && str_starts_with(ltrim($contents), '{')) {
                return $manifest;
            }
        } catch (JsonException) {
            // Use the same diagnostic for malformed JSON and non-object manifests.
        }

        throw new RuntimeException('Invalid JSON object in '.$path.'. Fix the manifest before running lqa:install.');
    }

    private function packageManager(array $manifest): string
    {
        $managers = [];
        foreach (self::LOCKFILES as $lockfile => $manager) {
            if (is_file($this->app->basePath($lockfile))) {
                $managers[] = $manager;
            }
        }

        $detected = array_values(array_unique($managers));
        if (count($detected) > 1) {
            throw new RuntimeException('Conflicting frontend lockfiles for '.implode(', ', $detected).'. Keep only the lockfiles for the package manager the host uses.');
        }

        $declared = $manifest['packageManager'] ?? null;
        if ($declared !== null) {
            if (!is_string($declared) || !preg_match('/\A(npm|pnpm|yarn|bun)@[^\s]+\z/', $declared, $parts)) {
                throw new RuntimeException('Set package.json packageManager to an npm, pnpm, yarn or bun version.');
            }

            if ($detected !== [] && $detected[0] !== $parts[1]) {
                throw new RuntimeException('The package.json packageManager does not match the host lockfile. Resolve the mismatch before installing.');
            }

            return $parts[1];
        }

        return $detected[0] ?? 'npm';
    }

    /** @return array<string, array<string, string>> */
    private function checkFrontendDependencies(array $manifest): array
    {
        $declared = [];
        foreach (['dependencies', 'devDependencies', 'optionalDependencies', 'peerDependencies'] as $section) {
            $dependencies = $manifest[$section] ?? [];
            if (!is_array($dependencies) || ($dependencies !== [] && array_is_list($dependencies))) {
                throw new RuntimeException("The package.json {$section} field must be an object.");
            }

            foreach (array_intersect_key($dependencies, self::FRONTEND_CONSTRAINTS) as $package => $constraint) {
                $required = self::FRONTEND_CONSTRAINTS[$package];

                if (!is_string($constraint) || !$this->overlaps($constraint, $required)) {
                    throw new RuntimeException("Cannot verify a compatible {$package} dependency in package.json ({$section}). LQA requires {$required}. Resolve the dependency before installing.");
                }

                $declared[$package] = $constraint;
            }
        }

        $vite = $declared['vite'] ?? '^7.0';
        if (!isset($declared['vite']) && isset($declared['laravel-vite-plugin'])) {
            $plugin = $declared['laravel-vite-plugin'];
            if (!$this->overlaps($plugin, '^2.0')) {
                $vite = $this->overlaps($plugin, '^3.0') ? '^8.0' : '^6.0 || ^7.0';
            }
        }

        $defaults = [
            'vite' => $vite,
            'laravel-vite-plugin' => match (true) {
                $this->overlaps($vite, '^7.0') => '^2.0',
                $this->overlaps($vite, '^8.0') => '^3.0',
                default => '~1.2.0',
            },
            '@vitejs/plugin-react' => '^5.2',
            'typescript' => '^5.9',
            'lucide-react' => '^1.0',
        ];

        $additions = [];
        foreach (array_diff_key(self::FRONTEND_CONSTRAINTS, $declared) as $package => $constraint) {
            $section = in_array($package, [
                '@inertiajs/react', 'react', 'react-dom', '@radix-ui/react-dialog',
                '@radix-ui/react-alert-dialog', '@radix-ui/react-select', 'react-dropzone', 'react-day-picker',
                '@dnd-kit/core', '@dnd-kit/sortable', '@dnd-kit/utilities',
                '@radix-ui/react-dropdown-menu', 'lucide-react', 'sonner', '@tanstack/react-table',
                '@tanstack/react-virtual', 'recharts', 'cmdk', '@tiptap/react', '@tiptap/starter-kit', '@tiptap/markdown',
            ], true) ? 'dependencies' : 'devDependencies';
            $additions[$section][$package] = $defaults[$package] ?? $constraint;
        }

        return $additions;
    }

    private function checkVitePeers(array $manifest): void
    {
        $dependencies = array_replace($manifest['devDependencies'] ?? [], $manifest['dependencies'] ?? []);
        $vite = $dependencies['vite'] ?? self::FRONTEND_CONSTRAINTS['vite'];

        foreach (['@vitejs/plugin-react', '@tailwindcss/vite', 'laravel-vite-plugin'] as $plugin) {
            if (!isset($dependencies[$plugin])) {
                continue;
            }

            $installed = $this->readManifest($this->app->basePath("node_modules/{$plugin}/package.json"));
            $version = $installed['version'] ?? null;
            $peer = $installed['peerDependencies']['vite'] ?? null;
            if (is_string($version) && is_string($peer) && Semver::satisfies($version, $dependencies[$plugin])
                && !$this->overlaps($vite, $peer)) {
                throw new RuntimeException("Installed {$plugin} {$version} requires Vite {$peer}, which conflicts with the host Vite declaration. Resolve the Vite peer dependency before installing.");
            }
        }
    }

    private function overlaps(string $first, string $second): bool
    {
        $parser = new VersionParser();

        try {
            return Intervals::haveIntersections($parser->parseConstraints($first), $parser->parseConstraints($second));
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    private function nodeMessage(): string
    {
        $process = new Process(['node', '--version'], timeout: 3);
        try {
            $process->run();
        } catch (ProcessException) {
            return 'Node could not be checked here. Verify the Node version in the frontend build environment.';
        }

        if (!$process->isSuccessful()) {
            return 'Node is unavailable here. Use a supported Node version in the frontend build environment.';
        }

        $version = ltrim(trim($process->getOutput()), 'v');
        $nodeConstraint = $this->readManifest($this->app->basePath('node_modules/vite/package.json'))['engines']['node'] ?? null;

        if (is_string($nodeConstraint) && !Semver::satisfies($version, $nodeConstraint)) {
            return "Node {$version} does not satisfy the installed Vite engine ({$nodeConstraint}). Select a compatible Node version before building.";
        }

        return "Node {$version} detected. Use the engine requirements of the Vite and React plugins chosen for the build.";
    }
}
