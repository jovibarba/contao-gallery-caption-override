<?php

declare(strict_types=1);

/*
 * Ermöglicht es, im Galerie-Content-Element (tl_content, Typ "gallery")
 * Untertitel, Alt-Text und Titel einzelner Bilder direkt am Element zu
 * überschreiben, ohne die globalen Metadaten der Datei in der
 * Dateiverwaltung zu ändern.
 * Siehe Jovibarba\ContaoGalleryCaption\Controller\ContentElement\GalleryController,
 * der diese Overrides beim Rendern anwendet, und
 * Jovibarba\ContaoGalleryCaption\Widget\GalleryFileTree, das die
 * Eingabefelder in die bestehende Bildvorschau injiziert.
 */

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Contao\DataContainer;
use Contao\Input;
use Jovibarba\ContaoGalleryCaption\Widget\GalleryCaptionsStore;
use Jovibarba\ContaoGalleryCaption\Widget\GalleryFileTree;

$GLOBALS['BE_FFL']['galleryFileTree'] = GalleryFileTree::class;
$GLOBALS['BE_FFL']['galleryCaptionsStore'] = GalleryCaptionsStore::class;

// Unsichtbares Speicherfeld für die Metadaten-Overrides (JSON,
// {uuid: {caption, alt, title}} - jeder der drei Schlüssel optional). Ohne
// eigenes POST-Feld würde Contao dieses DCA-Feld beim Speichern gar nicht
// erst verarbeiten, deshalb rendert GalleryCaptionsStore trotzdem ein
// (leeres) Hidden-Feld - die eigentlichen Werte kommen aus dem separaten
// POST-Array "gallery_caption_override", das GalleryFileTree injiziert.
// Ältere, vor Alt/Titel-Unterstützung gespeicherte Einträge sind ein reiner
// Caption-String statt eines Arrays - Jovibarba\ContaoGalleryCaption\MetadataOverrides::decode()
// liest dieses alte Format weiterhin.
$GLOBALS['TL_DCA']['tl_content']['fields']['multiSRCCaptions'] = [
    'label' => ['', ''],
    'inputType' => 'galleryCaptionsStore',
    'eval' => ['doNotShow' => true, 'tl_class' => 'clr'],
    'sql' => 'text NULL',
    'save_callback' => [
        static function (): string {
            $overrides = Input::post('gallery_caption_override');

            if (!\is_array($overrides)) {
                return '';
            }

            $result = [];

            foreach ($overrides as $uuid => $fields) {
                if (!\is_string($uuid) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) || !\is_array($fields)) {
                    continue;
                }

                $entry = [];

                foreach (['caption', 'alt', 'title'] as $key) {
                    $value = trim((string) ($fields[$key] ?? ''));

                    if ('' !== $value) {
                        $entry[$key] = $value;
                    }
                }

                if ($entry) {
                    $result[strtolower($uuid)] = $entry;
                }
            }

            return $result ? json_encode($result) : '';
        },
    ],
];

// Globaler Schalter pro Galerie-Element: nur wenn er aktiv ist, wendet
// GalleryController die oben gespeicherten Overrides überhaupt an - sonst
// gelten unverändert die Metadaten aus der Dateiverwaltung, auch wenn in den
// Bildfeldern bereits Text steht (der bleibt gespeichert, wirkt sich nur
// nicht aus). Default true: bestehende Galerien mit bereits gepflegten
// Caption-Overrides verhalten sich dadurch unverändert weiter wie vor
// Einführung dieses Schalters.
$GLOBALS['TL_DCA']['tl_content']['fields']['galleryOverwriteMeta'] = [
    'label' => ['Metadaten der Dateiverwaltung überschreiben', 'Verwendet die unten pro Bild eingetragenen Overrides für Untertitel, Alt-Text und Titel anstelle der Metadaten aus der Dateiverwaltung.'],
    'inputType' => 'checkbox',
    'eval' => ['tl_class' => 'clr'],
    'sql' => ['type' => 'boolean', 'default' => true],
];

// Nur beim Galerie-Element auf das eigene Widget umschalten, das die
// Caption-Eingaben in die Bildvorschau einfügt. tl_content.multiSRC wird
// projektweit auch von "downloads" (Core) und dem RockSolid Slider genutzt -
// deren Verhalten darf dadurch nicht verändert werden, deshalb der Check auf
// den Elementtyp. Der Core-eigene load_callback (setMultiSrcFlags) bleibt
// unverändert bestehen, dieser wird nur ergänzt.
$GLOBALS['TL_DCA']['tl_content']['fields']['multiSRC']['load_callback'][] = static function ($value, DataContainer $dc) {
    if ($dc->activeRecord && 'gallery' === $dc->activeRecord->type) {
        $GLOBALS['TL_DCA']['tl_content']['fields']['multiSRC']['inputType'] = 'galleryFileTree';
    }

    return $value;
};

// Zwei Schalter, mit denen sich pro Galerie steuern lässt, ob Bildtitel und
// Bildunterschrift (bzw. deren Override) in der Lightbox erscheinen sollen.
// Default true, damit sich das bisherige Verhalten für alle bestehenden
// Galerien nicht ändert. Ausgewertet in GalleryController (reicht die Werte
// als Figure-Optionen durch) und contao/templates/component/_figure.html.twig.
$GLOBALS['TL_DCA']['tl_content']['fields']['lightboxShowTitle'] = [
    'label' => ['Bildtitel in der Lightbox anzeigen', 'Zeigt den Titel des Bildes als Überschrift im Lightbox-Popup.'],
    'inputType' => 'checkbox',
    'eval' => ['tl_class' => 'w50'],
    'sql' => ['type' => 'boolean', 'default' => true],
];
$GLOBALS['TL_DCA']['tl_content']['fields']['lightboxShowCaption'] = [
    'label' => ['Bildunterschrift in der Lightbox anzeigen', 'Zeigt den (ggf. überschriebenen) Untertitel als Beschreibung im Lightbox-Popup.'],
    'inputType' => 'checkbox',
    'eval' => ['tl_class' => 'w50'],
    'sql' => ['type' => 'boolean', 'default' => true],
];

// Position von multiSRCCaptions in der Palette ist rein kosmetisch (das Feld
// ist unsichtbar) - GalleryFileTree liest die gespeicherten Overrides per
// eigener DB-Abfrage, nicht aus der Palette-Reihenfolge.
//
// Die neue Lightbox-Inhalte-Sektion wird bewusst NICHT an die vom
// glightbox-Fork erzeugte "glightbox_legend" angehängt: PaletteManipulator
// bräuchte dafür, dass jene Legend zum Zeitpunkt dieses Aufrufs bereits
// existiert, was von der Bundle-Ladereihenfolge abhinge (auch wenn dieses
// Bundle per ContaoManager\Plugin::setLoadAfter() nach GLightbox lädt,
// bleibt der direkte Zugriff auf eine fremde Legend fragil). Stattdessen
// wird an das Core-Feld "serverPagination" angehängt (immer vorhanden,
// unabhängig von der Ladereihenfolge) - eine eigene, standardmäßig
// eingeklappte Sektion.
PaletteManipulator::create()
    ->addField('multiSRCCaptions', 'multiSRC', PaletteManipulator::POSITION_BEFORE)
    ->addField('galleryOverwriteMeta', 'multiSRC', PaletteManipulator::POSITION_BEFORE)
    ->addLegend('lightbox_content_legend', 'image_legend', PaletteManipulator::POSITION_AFTER, true)
    ->addField(['lightboxShowTitle', 'lightboxShowCaption'], 'lightbox_content_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('gallery', 'tl_content')
;

// Den Bildquelle-Bereich (Dateiauswahl inkl. aller Untertitel-Felder)
// standardmäßig einklappen, damit das Formular bei vielen Bildern
// übersichtlich bleibt - genau wie "Vorlage", "Zugriff" etc. das bereits
// tun. PaletteManipulator kennt keine Operation, um das :hide-Flag einer
// bereits von Core definierten Legend nachträglich zu setzen, daher direkt
// als String-Ersetzung auf der fertigen Palette.
$GLOBALS['TL_DCA']['tl_content']['palettes']['gallery'] = str_replace(
    '{source_legend}',
    '{source_legend:hide}',
    $GLOBALS['TL_DCA']['tl_content']['palettes']['gallery'],
);
