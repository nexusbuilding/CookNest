<?php

declare(strict_types=1);

/** @var array $_ */
use OCA\CookNest\AppInfo\Application;
use OCP\Util;

Util::addScript(Application::APP_ID, Application::APP_ID . '-public');
Util::addStyle(Application::APP_ID, Application::APP_ID . '-public');
Util::addTranslations(Application::APP_ID);
?>
<div id="cooknest-public" data-token="<?= $this->e((string)$_['token']) ?>"></div>
