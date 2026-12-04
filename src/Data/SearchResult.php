<?php

namespace HoangPhamDev\LaravelQuickAdmin\Data;

use HoangPhamDev\LaravelQuickAdmin\Enums\AdminMenuLinkType;
use HoangPhamDev\LaravelQuickAdmin\Services\MenuDestination;
use InvalidArgumentException;

final readonly class SearchResult
{
    public function __construct(
        public string $title,
        public ?string $description,
        public string $url,
        public string $ability,
        public ?object $subject = null,
    ) {
        if (trim($title) === '' || trim($ability) === '') {
            throw new InvalidArgumentException('Search results require a title and a Gate ability.');
        }

        $type = str_starts_with($url, '/') ? AdminMenuLinkType::RootPath : AdminMenuLinkType::Url;
        if (!MenuDestination::valid($type, $url)) {
            throw new InvalidArgumentException('Search results require a local path or an HTTP(S) URL.');
        }
    }
}
