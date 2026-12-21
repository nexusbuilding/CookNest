<?php

declare(strict_types=1);

namespace OCA\CookNest\AppInfo;

use OCA\CookNest\BackgroundJob\CleanupImportsJob;
use OCA\CookNest\Dashboard\CookNestWidget;
use OCA\CookNest\Notification\Notifier;
use OCA\CookNest\Search\RecipeSearchProvider;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\BackgroundJob\IJobList;

final class Application extends App implements IBootstrap {
    public const APP_ID = 'cooknest';

    public function __construct() {
        parent::__construct(self::APP_ID);
    }

    public function register(IRegistrationContext $context): void {
        $context->registerDashboardWidget(CookNestWidget::class);
        $context->registerSearchProvider(RecipeSearchProvider::class);
        $context->registerNotifierService(Notifier::class);
    }

    public function boot(IBootContext $context): void {
        $context->injectFn(static function (IJobList $jobList): void {
            if (!$jobList->has(CleanupImportsJob::class, null)) {
                $jobList->add(CleanupImportsJob::class);
            }
        });
    }
}
