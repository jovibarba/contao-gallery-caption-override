<?php

declare(strict_types=1);

namespace Jovibarba\ContaoGalleryCaption\Widget;

use Contao\Widget;

/**
 * Invisible placeholder widget for tl_content.multiSRCCaptions. Contao only
 * runs a DCA field's save_callback if that field's own POST value is
 * present, so this renders a bare hidden input to satisfy that without
 * adding a visible/labelled row to the gallery content element's form. The
 * actual per-image captions are submitted separately (see GalleryFileTree,
 * POST field "gallery_caption_override") and read directly from Input::post()
 * in the save_callback defined in contao/dca/tl_content.php.
 */
class GalleryCaptionsStore extends Widget
{
    protected $blnSubmitInput = true;

    protected $strTemplate = 'be_widget';

    public function generate(): string
    {
        return '<input type="hidden" name="'.$this->strName.'" id="ctrl_'.$this->strId.'" value="">';
    }
}
