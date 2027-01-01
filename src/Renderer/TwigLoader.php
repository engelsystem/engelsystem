<?php

declare(strict_types=1);

namespace Engelsystem\Renderer;

use Twig\Error\LoaderError as ErrorLoader;
use Twig\Loader\FilesystemLoader as FilesystemLoader;

class TwigLoader extends FilesystemLoader
{
    /**
     * @throws ErrorLoader
     */
    public function findTemplate(string $name, bool $throw = true): ?string
    {
        $extension = '.twig';
        $extensionLength = mb_strlen($extension);
        if (mb_substr($name, -$extensionLength, $extensionLength) !== $extension) {
            $name .= $extension;
        }

        return parent::findTemplate($name, $throw);
    }

    /**
     * The extended template is chosen at compile time, so the cache key includes the loader paths
     */
    public function getCacheKey(string $name): string
    {
        return parent::getCacheKey($name) . ':' . implode(':', $this->getPaths());
    }
}
