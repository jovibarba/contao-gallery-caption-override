<?php

declare(strict_types=1);

namespace Jovibarba\ContaoGalleryCaption\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Loads this bundle's own config/services.yaml, so the #[AsContentElement]
 * controller gets autoconfigured without the consuming project needing to
 * add anything to its own config/services.yaml (see Contao's own
 * ContaoCoreExtension::load() for the same pattern).
 */
class ContaoGalleryCaptionOverrideExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../../config'));
        $loader->load('services.yaml');
    }
}
