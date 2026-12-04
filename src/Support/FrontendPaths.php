<?php

namespace HoangPhamDev\LaravelQuickAdmin\Support;

use Illuminate\Contracts\Config\Repository;
use LogicException;

final class FrontendPaths
{
    private readonly string $root;

    public function __construct(Repository $config)
    {
        $root = $config->get('lqa.paths.resources', 'resources');

        if (!is_string($root) || !preg_match('~\A[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\z~', $root)) {
            throw new LogicException('LQA paths.resources must be a relative directory inside the host application.');
        }

        $this->root = $root;
    }

    public function scripts(): string
    {
        return $this->root.'/js/lqa';
    }

    public function viteEntry(): string
    {
        return $this->scripts().'/app.tsx';
    }

    public function stylesheet(): string
    {
        return $this->root.'/css/lqa.css';
    }

    public function rootView(): string
    {
        return $this->root === 'resources' ? 'lqa.app' : 'lqa::app';
    }

    public function views(): string
    {
        return $this->root.'/views/lqa';
    }
}
