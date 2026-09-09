<?php

declare(strict_types=1);

namespace Jovibarba\ContaoGalleryCaption;

use Jovibarba\ContaoGalleryCaption\DependencyInjection\ContaoGalleryCaptionOverrideExtension;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class ContaoGalleryCaptionOverrideBundle extends Bundle
{
    public function getContainerExtension(): ContaoGalleryCaptionOverrideExtension
    {
        return new ContaoGalleryCaptionOverrideExtension();
    }

    /**
     * Symfony's default getPath() returns the directory of this class file
     * itself (src/), but this package's Contao resources (contao/dca/,
     * contao/templates/) live at the package root, next to src/ - same
     * reasoning as inspiredminds/contao-glightbox's own Bundle class.
     */
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
