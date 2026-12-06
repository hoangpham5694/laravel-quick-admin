<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

final class PublishComponentsCommand extends InstallCommand
{
    protected $signature = 'lqa:publish-components {--only=* : Relative component file} {--dry-run}';

    protected $description = 'Publish selected missing LQA components';
}
