<?php

declare(strict_types=1);

namespace Jovibarba\ContaoGalleryCaption\Controller\ContentElement;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Exception\PageNotFoundException;
use Contao\CoreBundle\Exception\PageOutOfRangeException;
use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\FilesystemUtil;
use Contao\CoreBundle\Filesystem\SortMode;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Image\Studio\Figure;
use Contao\CoreBundle\Image\Studio\Studio;
use Contao\CoreBundle\Pagination\PaginationConfig;
use Contao\CoreBundle\Pagination\PaginationFactoryInterface;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\FrontendUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces the core "gallery" content element so that each image's caption
 * can be overridden per use (field multiSRCCaptions, a JSON map of file
 * UUID => caption text) instead of always falling back to the file's global
 * metadata in tl_files. Everything else matches the core implementation.
 */
#[AsContentElement('gallery', category: 'media', priority: 10)]
class GalleryController extends AbstractContentElementController
{
    public function __construct(
        private readonly Security $security,
        #[Autowire(service: 'contao.filesystem.virtual.files')]
        private readonly VirtualFilesystem $filesStorage,
        private readonly Studio $studio,
        private readonly PaginationFactoryInterface $paginationFactory,
        #[Autowire('%contao.image.valid_extensions%')]
        private readonly array $validExtensions,
    ) {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $filesystemItems = FilesystemUtil::listContentsFromSerialized($this->filesStorage, $this->getSources($model))
            ->filter(fn ($item) => \in_array($item->getExtension(true), $this->validExtensions, true))
        ;

        if ($sortMode = SortMode::tryFrom($model->sortBy)) {
            $filesystemItems = $filesystemItems->sort($sortMode);
        }

        $template->set('sort_mode', $sortMode);
        $template->set('randomize_order', $randomize = 'random' === $model->sortBy);

        if ($model->numberOfItems > 0 && !$randomize) {
            $filesystemItems = $filesystemItems->limit($model->numberOfItems);
        }

        $template->set('limit', $model->numberOfItems > 0 && $randomize ? $model->numberOfItems : null);

        $captionOverrides = json_decode((string) ($model->multiSRCCaptions ?: ''), true);
        $captionOverrides = \is_array($captionOverrides) ? $captionOverrides : [];

        $figureBuilder = $this->studio
            ->createFigureBuilder()
            ->setSize($model->size)
            ->setLightboxGroupIdentifier('lb'.$model->id)
            ->enableLightbox($model->fullsize)
            // Read in contao/templates/component/_figure.html.twig as
            // figure.options.lightbox_show_*. Deliberately not passed via
            // $template->set(): gallery.html.twig pulls that partial in
            // through nested {% use %}/{% with %} trait calls, and a plain
            // top-level template variable doesn't reliably survive that
            // chain, whereas figure.options travels with the Figure object
            // itself and is guaranteed to be in scope.
            ->setOptions([
                'lightbox_show_title' => (bool) $model->lightboxShowTitle,
                'lightbox_show_caption' => (bool) $model->lightboxShowCaption,
            ])
        ;

        // The builder is reused for every image, so the override must be set
        // (or explicitly cleared) on every iteration - otherwise one image's
        // caption would leak into the next image that has no override.
        $imageList = array_filter(array_map(
            function (FilesystemItem $filesystemItem) use ($figureBuilder, $captionOverrides): Figure|null {
                $uuid = strtolower((string) $filesystemItem->getUuid());
                $caption = $captionOverrides[$uuid] ?? null;

                $figureBuilder->setOverwriteMetadata(
                    \is_string($caption) && '' !== $caption ? new Metadata([Metadata::VALUE_CAPTION => $caption]) : null,
                );

                return $figureBuilder
                    ->fromStorage($this->filesStorage, $filesystemItem->getPath())
                    ->buildIfResourceExists()
                ;
            },
            iterator_to_array($filesystemItems),
        ));

        if (!$imageList) {
            return new Response();
        }

        if ($model->perPage > 0 && $model->serverPagination && !$randomize) {
            $param = 'page_g'.$model->id;

            try {
                $pagination = $this->paginationFactory->create(new PaginationConfig($param, \count($imageList), $model->perPage));
            } catch (PageOutOfRangeException $e) {
                throw new PageNotFoundException(\sprintf('Page not found: %s', $request->getUri()), previous: $e);
            }

            $template->set('pagination', $pagination);
            $imageList = $pagination->getItemsForPage($imageList);
        }

        $template->set('images', $imageList);
        $template->set('items_per_page', $model->perPage ?: null);
        $template->set('items_per_row', $model->perRow ?: null);

        return $template->getResponse();
    }

    /**
     * @return string|array<string>
     */
    private function getSources(ContentModel $model): array|string
    {
        if ($model->useHomeDir) {
            $user = $this->security->getUser();

            if ($user instanceof FrontendUser && $user->assignDir && $user->homeDir) {
                return $user->homeDir;
            }
        }

        return $model->multiSRC ?? [];
    }
}
