# Changelog

## [1.0.5] - 2026-12-28

### Fixed
- The "more stages" line and the "Pathway Complete" banner can now be translated. They were the last two texts written in English in the block's code (issue #1). Nothing to do after upgrading.

## [1.0.4] - 2026-12-07

### Fixed
- Keeps working with Training Pathways 1.1.1 and later, which renamed its database tables. Older
  Training Pathways versions keep working too. Nothing to do after upgrading.

## [1.0.3] - 2026-12-07

### Changed
- Supports Moodle 5.3. The declared supported range now runs to Moodle 5.3 (tested on 5.3.2), so the plugins overview no longer warns that this plugin does not support the site's Moodle version. Also tidies the code so it passes Moodle's own plugin checks (code style, documentation and build files only; no change to how it works). Nothing to do after upgrading.

## [1.0.2] - 2026-10-12

- Require the compatible Training Pathways parent release.
- Align the declared compatibility target with the training suite.
- Retain the free learner companion block for assigned training pathways.
