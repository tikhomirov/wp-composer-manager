<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager;

use Rwsite\ComposerManager\Admin\AdminPage;
use Rwsite\ComposerManager\Admin\QueueAjaxController;
use Rwsite\ComposerManager\Admin\SearchAjaxController;
use Rwsite\ComposerManager\Http\WordPressHttpClient;
use Rwsite\ComposerManager\Packages\GitHubProvider;
use Rwsite\ComposerManager\Packages\PackagistProvider;
use Rwsite\ComposerManager\Packages\SearchCatalog;
use Rwsite\ComposerManager\Packages\WordPressProvider;
use Rwsite\ComposerManager\Queue\CliWorker;
use Rwsite\ComposerManager\Queue\JobRepository;

final class Plugin
{
    public function boot(): void
    {
        global $wpdb;

        $jobs = new JobRepository($wpdb);
        if (get_option('rwcm_schema_version') !== '1') {
            $jobs->install();
        }

        $http = new WordPressHttpClient();
        $catalog = new SearchCatalog([
            'composer'  => new PackagistProvider($http),
            'github'    => new GitHubProvider($http),
            'wordpress' => new WordPressProvider($http),
        ]);

        (new AdminPage())->register();
        (new SearchAjaxController($catalog))->register();
        (new QueueAjaxController($jobs))->register();
        (new CliWorker($jobs))->register();
    }
}
