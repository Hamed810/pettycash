<?php

declare(strict_types=1);

use OCP\Util;

/** @var array $_ */
/** @var \OCP\IL10N $l */
if (($_['authorized'] ?? false) !== true) {
    ?>
    <div class="section" role="alert" data-test="pettycash-native-forbidden">
        <p><?php p($l->t('settingsAdmin.forbidden')); ?></p>
    </div>
    <?php
    return;
}

// Same asset convention as templates/main.php. Util loads the app locale before the script.
Util::addScript('pettycash', 'pettycash-admin');
Util::addStyle('pettycash', 'pettycash-admin');
?>
<div id="pettycash-admin-settings" class="section" data-application-url="<?php p($_['applicationUrl']); ?>">
    <h2><?php p($l->t('settingsAdmin.title')); ?></h2>
    <p role="status"><?php p($l->t('settingsAdmin.initializing')); ?></p>
    <p><a href="<?php p($_['applicationUrl']); ?>#/admin/configuration?legacy=1"><?php p($l->t('settingsAdmin.legacyLink')); ?></a></p>
</div>
