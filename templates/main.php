<?php

declare(strict_types=1);

use OCP\Util;

Util::addScript('pettycash', 'pettycash-main');
Util::addStyle('pettycash', 'pettycash-main');
?>
<div id="pettycash-app" dir="rtl" data-native-settings-url="<?php p($_['nativeSettingsUrl'] ?? ''); ?>"></div>
