<?php

declare(strict_types=1);

namespace Jovibarba\ContaoGalleryCaption\Widget;

use Contao\ContentModel;
use Contao\FilesModel;
use Contao\FileTree;
use Contao\Input;
use Contao\StringUtil;

/**
 * Same as the core file tree widget, but used only for the gallery content
 * element's multiSRC field: injects one caption-override textarea per
 * selected image directly into the existing thumbnail preview list, so
 * editors don't have to leave the content element to change a caption for
 * this one gallery. The actual values are saved via the sibling
 * multiSRCCaptions field/widget, keyed by file UUID.
 */
class GalleryFileTree extends FileTree
{
    public function generate()
    {
        $html = parent::generate();

        $files = FilesModel::findMultipleByUuids((array) $this->varValue);

        if (null === $files) {
            return $html;
        }

        $storedOverrides = $this->getStoredCaptionOverrides();
        $postOverrides = Input::post('gallery_caption_override');

        while ($files->next()) {
            $uuid = strtolower(StringUtil::binToUuid($files->uuid));
            $value = $storedOverrides[$uuid] ?? '';

            if (\is_array($postOverrides) && isset($postOverrides[$uuid])) {
                $value = $postOverrides[$uuid];
            }

            $textarea = '<textarea class="gallery-caption-override" name="gallery_caption_override['.$uuid.']"'
                .' placeholder="Untertitel für dieses Bild überschreiben" rows="2"'
                .' style="display:block;width:100%;margin-top:4px;box-sizing:border-box;font:inherit;">'
                .StringUtil::specialchars($value)
                .'</textarea>';

            // Inserted right before the closing </li> of this specific
            // thumbnail (not right after the opening tag), so it appears
            // below the image rather than above/beside it.
            $html = preg_replace_callback(
                '/(data-id="'.preg_quote($uuid, '/').'">)(.*?)(<\/li>)/s',
                static fn (array $matches): string => $matches[1].$matches[2].$textarea.$matches[3],
                $html,
                1,
            );
        }

        return $this->wrapWithOwnLayout($html);
    }

    /**
     * The core backend theme renders .sgallery as a CSS grid of fixed
     * 100x75px tiles (see contao/themes/flexible/styles/components/gallery.pcss),
     * which is also used, unmodified, by the "downloads" element and the
     * RockSolid Slider - so this can't be changed globally. Marking our own
     * wrapper with a distinguishing class and adding scoped, higher-specificity
     * rules lets the caption textareas get their own full-width row below
     * each thumbnail without touching that shared stylesheet or any other
     * widget that reuses the same class.
     */
    private function wrapWithOwnLayout(string $html): string
    {
        $style = '<style>'
            .'.gallery-caption-picker ul.sgallery{grid-template-columns:repeat(auto-fit,minmax(320px,1fr))!important;grid-auto-rows:auto!important;}'
            .'.gallery-caption-picker ul.sgallery>li{flex-direction:column;align-items:flex-start!important;justify-content:flex-start!important;min-height:0!important;padding:6px 8px;}'
            .'</style>';

        return $style.str_replace(
            'data-controller="contao--input-map"',
            'class="gallery-caption-picker" data-controller="contao--input-map"',
            $html,
        );
    }

    /**
     * Deliberately re-fetches the record instead of using $this->activeRecord:
     * backend widgets are rendered lazily through a Twig surrogate in Contao
     * 5.7, by which point the (already deprecated) activeRecord property no
     * longer reliably reflects fields added after the widget was built.
     *
     * @return array<string, string>
     */
    private function getStoredCaptionOverrides(): array
    {
        $model = ContentModel::findById($this->currentRecord);
        $data = json_decode((string) ($model?->multiSRCCaptions ?? ''), true);

        return \is_array($data) ? $data : [];
    }
}
