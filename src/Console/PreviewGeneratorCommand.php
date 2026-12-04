<?php

namespace HoangPhamDev\LaravelQuickAdmin\Console;

use HoangPhamDev\LaravelQuickAdmin\Generation\GenerationPreview;
use HoangPhamDev\LaravelQuickAdmin\Generation\GeneratorContract;
use Illuminate\Console\Command;
use HoangPhamDev\LaravelQuickAdmin\Generation\StubRenderer;
use HoangPhamDev\LaravelQuickAdmin\Generation\GenerationWriter;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

abstract class PreviewGeneratorCommand extends Command
{
    final public function handle(GeneratorContract $contract, StubRenderer $renderer, GenerationWriter $writer): int
    {
        try {
            $preview = $this->plan($contract);
            $dryRun = (bool) $this->option("dry-run");
            $writer->run($preview, $renderer->render($preview), $dryRun);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->output->writeln('Title: '.$preview->title, OutputInterface::OUTPUT_RAW);
        if ($preview->source !== null) {
            $this->line('Model: '.$preview->source->modelClass);
            $this->line('Table: '.$preview->source->table);
            $this->line('Connection: '.$preview->source->connection);
        }
        if ($preview->schema !== null) {
            $this->output->writeln('Primary key: '.(implode(', ', $preview->schema->primaryKey) ?: '(none)'), OutputInterface::OUTPUT_RAW);
            foreach ($preview->schema->warnings as $warning) {
                $this->output->writeln('Warning: '.$warning, OutputInterface::OUTPUT_RAW);
            }
        }
        $this->line('Route: '.$preview->uri.' ('.$preview->indexRoute.')');
        foreach ($preview->files as $path) {
            $this->line('  Plan '.$path);
        }
        if ($preview->withMenu) {
            $this->line('  Plan menu item for '.$preview->indexRoute);
        }
        $this->info($dryRun ? 'Dry-run only. No files, routes or menu records were written.' : 'Scaffold applied.');

        return self::SUCCESS;
    }

    abstract protected function plan(GeneratorContract $contract): GenerationPreview;

    protected function value(string $name): ?string
    {
        $value = $this->option($name);
        if ($value === null && !$this->input->hasParameterOption('--'.$name, true)) {
            return null;
        }
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('--'.$name.' requires a non-empty value.');
        }

        return trim($value);
    }
}
