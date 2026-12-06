<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

use HoangPhamDev\LaravelQuickAdmin\Generation\GenerationPreview;
use HoangPhamDev\LaravelQuickAdmin\Generation\GeneratorContract;

final class GenerateCrudCommand extends PreviewGeneratorCommand
{
    protected $signature = 'lqa:generate-crud
        {--model= : Eloquent FQCN or host Models basename (exclusive with --table)}
        {--table= : Unqualified database table (exclusive with --model)}
        {--model-class= : For --table, model basename or FQCN in the host Models namespace}
        {--connection= : Configured DB connection (must match an existing model)}
        {--schema= : Versioned JSON file with overrides for inferred fields}
        {--route= : Kebab-case URL segment (default: plural model name or table name)}
        {--title= : Display title (default: title from the route)}
        {--with-policy : Include a policy scaffold}
        {--with-bulk-delete : Enable scoped bulk deletion}
        {--with-menu : Create a menu entry when applying}
        {--dry-run : Validate input and preview paths without writing}';

    protected $description = 'Generate a CRUD module from an Eloquent model or a table';

    protected function plan(GeneratorContract $contract): GenerationPreview
    {
        return $contract->crud(
            $this->value('model'),
            $this->value('table'),
            $this->value('model-class'),
            $this->value('connection'),
            $this->value('route'),
            $this->value('title'),
            (bool) $this->option('with-policy'),
            (bool) $this->option('with-menu'),
            $this->value('schema'),
            (bool) $this->option('with-bulk-delete'),
        );
    }
}
