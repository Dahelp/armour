# Category header cutouts

Created with the built-in ImageGen editing tool, using the existing generated homepage illustrations as edit targets. Source files remain in `public/images/home-selection/`; category-only transparent WebP copies are in `public/images/category-hero/`.

Assets: `wheel-loader`, `forklift`, `skid-steer`, `backhoe-loader`, `wheeled-excavator`, `atv`, `wheel-rim`, `tire-tube`, `filters` (all `.webp`).

Prompt set (one call for each named asset):

> Background-extraction only. Remove the entire pale studio background and floor to real transparent alpha, including empty gaps inside the subject. Preserve the complete subject, original mechanical construction, viewpoint, navy/green/black colors and natural lighting. Keep every object fully visible with transparent padding. Do not crop, recolor, add objects, text, backdrop, rectangular matte or a drawn checkerboard. Output one transparent PNG cutout suitable for a pale website header.

The wheel-loader prompt additionally singled out its full bucket, wheels, mirrors and cab. The remaining prompts explicitly required transparency in rim/inner-tube holes and fork gaps.

Outputs were inspected individually, checked for alpha, and exported as 768 x 512 WebP at quality 88 with the alpha channel retained. The renderer uses contain sizing and surrounding CSS padding, with no background blending or divider. File integrity, corner transparency and visible subject presence are checked in `EquipmentCatalogTest.php`.
