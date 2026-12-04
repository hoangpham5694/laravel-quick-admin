<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

use HoangPhamDev\LaravelQuickAdmin\Generation\GenerationPreview;
use HoangPhamDev\LaravelQuickAdmin\Generation\GeneratorContract;

final class GenerateUiCommand extends PreviewGeneratorCommand
{
    protected $signature = 'lqa:generate-ui
        {name : PHP-style UI resource name, for example ProductCategory}
        {--route= : Kebab-case URL segment (default: plural resource name)}
        {--title= : Display title (default: title from the route)}
        {--with-menu : Create a menu entry when applying}
        {--dry-run : Validate input and preview paths without writing}';

    protected $description = 'Generate a standalone Inertia UI scaffold';

    protected function plan(GeneratorContract $contract): GenerationPreview
    {
        return $contract->ui(
            $this->argument('name'),
            $this->value('route'),
            $this->value('title'),
            (bool) $this->option('with-menu'),
        );
    }
}
