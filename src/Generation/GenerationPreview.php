<?php

namespace HoangPhamDev\LaravelQuickAdmin\Generation;

final readonly class GenerationPreview
{
    /** @param list<string> $files */
    public function __construct(
        public string $title,
        public string $uri,
        public string $indexRoute,
        public array $files,
        public bool $withMenu,
        public ?CrudSource $source = null,
        public ?SchemaMetadata $schema = null,
        public array $overrides = [],
        public bool $bulkDelete = false,
    ) {
    }

    public function resource(ResourceDefinitionFactory $factory): ResourceDefinition
    {
        if ($this->schema === null) {
            throw new \LogicException("Only a CRUD preview has a resource definition.");
        }

        return $factory->make($this->schema, $this->uri, $this->indexRoute, basename($this->uri), $this->title, $this->overrides);
    }
}
