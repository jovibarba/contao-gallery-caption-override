<?php

declare(strict_types=1);

namespace Jovibarba\ContaoGalleryCaption\Widget;

use Contao\ArticleModel;
use Contao\ContentModel;
use Contao\CoreBundle\Util\LocaleUtil;
use Contao\FilesModel;
use Contao\FileTree;
use Contao\Input;
use Contao\PageModel;
use Contao\StringUtil;
use Jovibarba\ContaoGalleryCaption\MetadataOverrides;

/**
 * Same as the core file tree widget, but used only for the gallery content
 * element's multiSRC field: injects one set of override textareas
 * (caption, alt, title) per selected image directly into the existing
 * thumbnail preview list, so editors don't have to leave the content
 * element to change these for this one gallery. The actual values are
 * saved via the sibling multiSRCCaptions field/widget, keyed by file UUID.
 *
 * An empty field falls back to the file manager's metadata at render time, so
 * that text is shown as the field's placeholder, next to a button that copies
 * it into the field as a starting point.
 */
class GalleryFileTree extends FileTree
{
    /**
     * @var array<string, string>
     */
    private const FIELD_LABELS = [
        'caption' => 'Untertitel',
        'alt' => 'Alt-Text',
        'title' => 'Titel',
    ];

    public function generate()
    {
        $html = parent::generate();

        $files = FilesModel::findMultipleByUuids((array) $this->varValue);

        if (null === $files) {
            return $html;
        }

        $storedOverrides = MetadataOverrides::decode($this->getStoredOverridesJson());
        $postOverrides = Input::post('gallery_caption_override');
        $postOverrides = \is_array($postOverrides) ? $postOverrides : [];
        $locales = $this->getPageLocales();

        while ($files->next()) {
            $uuid = strtolower(StringUtil::binToUuid($files->uuid));
            $values = $storedOverrides[$uuid] ?? [];

            if (isset($postOverrides[$uuid]) && \is_array($postOverrides[$uuid])) {
                foreach (array_keys(self::FIELD_LABELS) as $key) {
                    if (isset($postOverrides[$uuid][$key]) && \is_string($postOverrides[$uuid][$key])) {
                        $values[$key] = $postOverrides[$uuid][$key];
                    }
                }
            }

            $fileTexts = $this->getFileTexts($files->current(), $locales);
            $fields = '';

            foreach (self::FIELD_LABELS as $key => $label) {
                $fields .= $this->renderField($uuid, $key, $label, $values[$key] ?? '', $fileTexts[$key] ?? '');
            }

            // Inserted right before the closing </li> of this specific
            // thumbnail (not right after the opening tag), so it appears
            // below the image rather than above/beside it.
            $html = preg_replace_callback(
                '/(data-id="'.preg_quote($uuid, '/').'">)(.*?)(<\/li>)/s',
                static fn (array $matches): string => $matches[1].$matches[2].$fields.$matches[3],
                $html,
                1,
            );
        }

        return $this->wrapWithOwnLayout($html);
    }

    private function renderField(string $uuid, string $key, string $label, string $value, string $fileText): string
    {
        $button = '';

        // Self-contained inline handler, because the picker replaces this
        // markup via Ajax whenever the image selection changes.
        if ('' !== $fileText) {
            $button = '<button type="button" class="gallery-caption-copy" title="Text aus der Dateiverwaltung in das Feld kopieren"'
                .' onclick="var t=this.closest(\'.gallery-caption-field\').querySelector(\'textarea\');'
                .'if(!t.value.trim()||t.value===t.placeholder||confirm(\'Den eingetragenen Text durch den Text aus der Dateiverwaltung ersetzen?\')){t.value=t.placeholder;t.focus()}">'
                .'Übernehmen</button>';
        }

        $id = 'gallery_caption_'.$uuid.'_'.$key;

        return '<div class="gallery-caption-field">'
            .'<div class="gallery-caption-head"><label for="'.$id.'">'.$label.'</label>'.$button.'</div>'
            .'<textarea class="gallery-caption-override" id="'.$id.'" name="gallery_caption_override['.$uuid.']['.$key.']"'
            .' placeholder="'.StringUtil::specialchars('' !== $fileText ? $fileText : 'Kein Text in der Dateiverwaltung').'" rows="2">'
            .StringUtil::specialchars($value)
            .'</textarea></div>';
    }

    /**
     * @param list<string> $locales
     *
     * @return array<string, string>
     */
    private function getFileTexts(FilesModel $file, array $locales): array
    {
        // Without a page (e.g. a gallery in a news item), use the first
        // language that has any metadata.
        if (!$locales) {
            $locales = array_map('strval', array_keys(StringUtil::deserialize($file->meta, true)));
        }

        $metadata = $file->getMetadata(...$locales);

        if (null === $metadata) {
            return [];
        }

        return [
            'caption' => trim($metadata->getCaption()),
            'alt' => trim($metadata->getAlt()),
            'title' => trim($metadata->getTitle()),
        ];
    }

    /**
     * Same order as FigureBuilder uses in the front end: the page's language,
     * then the fallback language of its root page.
     *
     * @return list<string>
     */
    private function getPageLocales(): array
    {
        $element = ContentModel::findById($this->currentRecord);

        // Nested elements belong to another content element
        while (null !== $element && 'tl_content' === $element->ptable) {
            $element = ContentModel::findById($element->pid);
        }

        if (null === $element || 'tl_article' !== $element->ptable) {
            return [];
        }

        $page = PageModel::findWithDetails(ArticleModel::findById($element->pid)?->pid);

        if (null === $page) {
            return [];
        }

        $locales = array_filter([(string) $page->language, (string) $page->rootFallbackLanguage]);

        return array_values(array_unique(array_map(LocaleUtil::formatAsLocale(...), $locales)));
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
            .'.gallery-caption-field{width:100%;margin-top:6px;}'
            .'.gallery-caption-head{display:flex;justify-content:space-between;align-items:center;gap:8px;min-height:24px;}'
            .'.gallery-caption-head label{font-weight:600;}'
            .'.gallery-caption-field .gallery-caption-copy{margin:0;padding:2px 8px;font-size:.75rem;line-height:1.4;cursor:pointer;}'
            .'.gallery-caption-field textarea{display:block;width:100%;margin-top:2px;box-sizing:border-box;font:inherit;}'
            .'.gallery-caption-field textarea::placeholder{color:#888;opacity:1;}'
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
     */
    private function getStoredOverridesJson(): string
    {
        $model = ContentModel::findById($this->currentRecord);

        return (string) ($model?->multiSRCCaptions ?? '');
    }
}
