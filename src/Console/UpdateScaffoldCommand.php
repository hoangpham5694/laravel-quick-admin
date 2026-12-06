<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

final class UpdateScaffoldCommand extends InstallCommand
{
    protected $signature = 'lqa:update-scaffold {--dry-run} {--diff : Print diffs using Git}';

    protected $description = 'Update original LQA scaffold files and back up replaced files';
}
