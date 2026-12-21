<?php

declare(strict_types=1);

use OCA\CookNest\AppInfo\Application;
use OCP\Util;

Util::addScript(Application::APP_ID, Application::APP_ID . '-main');
Util::addStyle(Application::APP_ID, Application::APP_ID . '-main');
Util::addTranslations(Application::APP_ID);
?>
<div id="cooknest"></div>
