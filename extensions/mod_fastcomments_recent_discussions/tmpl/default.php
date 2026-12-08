<?php

/**
 * @package     FastComments\Module\RecentDiscussions
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * @var array $widget  Render data from the module helper (empty when unconfigured).
 */

defined('_JEXEC') or die;

if (empty($widget)) {
    return;
}

$src       = htmlspecialchars($widget['cdnUrl'] . '/js/' . $widget['file'], ENT_QUOTES, 'UTF-8');
$elementId = htmlspecialchars($widget['elementId'], ENT_QUOTES, 'UTF-8');
?>
<div id="<?php echo $elementId; ?>"></div>
<script defer src="<?php echo $src; ?>"></script>
<script>
(function () {
    var initFn = <?php echo json_encode($widget['initFn']); ?>;
    var elId = <?php echo json_encode($widget['elementId']); ?>;
    var config = <?php echo $widget['configJson']; ?>;
    var attempts = 0;
    function init() {
        var el = document.getElementById(elId);
        if (el && window[initFn]) {
            window[initFn](el, config);
            return;
        }
        if (++attempts < 200) {
            setTimeout(init, attempts < 50 ? 50 : 500);
        }
    }
    init();
})();
</script>
