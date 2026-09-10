# contao-gallery-caption-override

Contao 5 bundle that adds per-image caption overrides to the `gallery` content
element, a per-gallery toggle for showing the title/caption in the GLightbox
popup, and a collapsible, wider caption editor in the backend.

## Requirements

- Contao `^5.6`
- `inspiredminds/contao-glightbox` (`dev-backend-config`, hard dependency)

## Installation

Add the VCS repositories for this package and its GLightbox dependency to
your project's `composer.json`, then require the package:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/jovibarba/contao-gallery-caption-override"
        },
        {
            "type": "vcs",
            "url": "https://github.com/Jovibarba/contao-glightbox"
        }
    ]
}
```

```bash
composer require jovibarba/contao-gallery-caption-override:dev-main
```
