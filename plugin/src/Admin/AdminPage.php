<?php

declare(strict_types=1);

namespace Rwsite\ComposerManager\Admin;

use Rwsite\ComposerManager\Packages\SearchSource;

final class AdminPage
{
    private const PAGE_SLUG = 'wp-composer-manager';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function addMenu(): void
    {
        add_menu_page(
            __('Composer Manager', 'wp-composer-manager'),
            __('Composer Manager', 'wp-composer-manager'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render'],
            'dashicons-admin-plugins',
            59,
        );
    }

    public function enqueueAssets(string $hookSuffix): void
    {
        if (! str_contains($hookSuffix, self::PAGE_SLUG)) {
            return;
        }

        wp_enqueue_script(
            'rwcm-admin',
            plugins_url('../assets/admin.js', __FILE__),
            [],
            '0.1.0',
            true,
        );
        wp_localize_script('rwcm-admin', 'rwcmConfig', [
            'ajaxUrl'        => admin_url('admin-ajax.php'),
            'nonce'          => wp_create_nonce('rwcm_search'),
            'operationNonce' => wp_create_nonce('rwcm_operation'),
            'workerCommand'  => 'php ' . __DIR__ . '/../../engine/bin/wp-composer queue:work --root=' . $this->siteRoot() . ' --once=true',
            'strings'        => [
                'searching'       => __('Searching…', 'wp-composer-manager'),
                'empty'           => __('No packages found.', 'wp-composer-manager'),
                'error'           => __('Search failed. Try again later.', 'wp-composer-manager'),
                'checking'        => __('Checking dependency compatibility…', 'wp-composer-manager'),
                'queued'          => __('Task queued. Waiting for the configured CLI cron worker…', 'wp-composer-manager'),
                'solverPassed'    => __('Dependency check passed.', 'wp-composer-manager'),
                'install'         => __('Install package', 'wp-composer-manager'),
                'confirmInstall'  => __('Install selected package', 'wp-composer-manager'),
                'migrationPlan'   => __('Check migration layout', 'wp-composer-manager'),
                'constraint'      => __('Version constraint (for example ^1.2)', 'wp-composer-manager'),
                'packageName'     => __('Composer package name (vendor/package)', 'wp-composer-manager'),
                'check'           => __('Check compatibility', 'wp-composer-manager'),
                'install'         => __('Install', 'wp-composer-manager'),
                'update'          => __('Update', 'wp-composer-manager'),
                'confirmUpdate'   => __('Update this Composer dependency and its dependencies?', 'wp-composer-manager'),
                'checkUpdate'     => __('Check update compatibility', 'wp-composer-manager'),
                'update'          => __('Update', 'wp-composer-manager'),
                'confirmUpdate'   => __('Update this Composer dependency and its dependencies?', 'wp-composer-manager'),
                'checkUpdate'     => __('Check update compatibility', 'wp-composer-manager'),
                'failed'          => __('Task failed.', 'wp-composer-manager'),
                'pending'         => __('Queued; waiting for the CLI cron worker.', 'wp-composer-manager'),
                'workerHint'      => __('Configure the system cron command shown above. The browser does not run Composer.', 'wp-composer-manager'),
                'planPassed'      => __('Composer found a compatible dependency solution. Review the package and confirm installation.', 'wp-composer-manager'),
                'migrationResult' => __('Read-only migration plan result:', 'wp-composer-manager'),
            ],
        ]);
    }

    public function render(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage packages.', 'wp-composer-manager'), '', ['response' => 403]);
        }

        $activeTab = sanitize_key(wp_unslash($_GET['tab'] ?? 'composer'));
        $activeTab = in_array($activeTab, ['composer', 'github', 'wordpress', 'migration'], true) ? $activeTab : 'composer';
        $tabs = [
            'composer'  => __('Composer packages', 'wp-composer-manager'),
            'github'    => __('GitHub repositories', 'wp-composer-manager'),
            'wordpress' => __('WordPress packages', 'wp-composer-manager'),
            'migration' => __('Migration', 'wp-composer-manager'),
        ];
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Composer WordPress Manager', 'wp-composer-manager'); ?></h1>
            <nav class="nav-tab-wrapper" aria-label="<?php echo esc_attr__('Package sources', 'wp-composer-manager'); ?>">
                <?php foreach ($tabs as $tab => $label) { ?>
                    <?php $url = add_query_arg(['page' => 'wp-composer-manager', 'tab' => $tab], admin_url('admin.php')); ?>
                    <a class="nav-tab <?php echo $activeTab === $tab ? 'nav-tab-active' : ''; ?>"
                       href="<?php echo esc_url($url); ?>">
                        <?php echo esc_html($label); ?>
                    </a>
                <?php } ?>
            </nav>
            <p><?php echo esc_html__('Composer work runs in a separate CLI worker. Configure a system cron entry for this command:', 'wp-composer-manager'); ?></p>
            <p><code><?php echo esc_html('* * * * * ' . 'php ' . __DIR__ . '/../../engine/bin/wp-composer queue:work --root=' . $this->siteRoot() . ' --once=true'); ?></code></p>
            <?php if ($activeTab === 'migration') { ?>
                <section class="rwcm-migration" data-source="migration">
                    <h2><?php echo esc_html__('Migration preflight', 'wp-composer-manager'); ?></h2>
                <p><?php echo esc_html__('The preflight is read-only. It inspects only WordPress core paths and never enumerates, copies, hashes, or changes wp-content, including uploads.', 'wp-composer-manager'); ?></p>
                    <button class="button button-primary rwcm-migration-plan" type="button"><?php echo esc_html__('Check migration layout', 'wp-composer-manager'); ?></button>
                    <p class="rwcm-status" role="status" aria-live="polite"></p>
                </section>
            <?php } else { ?>
                <?php $source = SearchSource::from($activeTab); ?>
                <section class="rwcm-catalog" data-source="<?php echo esc_attr($activeTab); ?>">
                    <h2><?php echo esc_html($this->label($source)); ?></h2>
                    <p><?php echo esc_html($this->description($source)); ?></p>
                    <form class="rwcm-search-form">
                        <label for="rwcm-search-term"><?php echo esc_html__('Search packages', 'wp-composer-manager'); ?></label>
                        <input id="rwcm-search-term" name="term" type="search" maxlength="200" required autocomplete="off">
                        <?php if ($activeTab === SearchSource::WORDPRESS->value) { ?>
                            <label for="rwcm-wordpress-kind"><?php echo esc_html__('Package type', 'wp-composer-manager'); ?></label>
                            <select id="rwcm-wordpress-kind" name="kind">
                                <option value="plugin"><?php echo esc_html__('Plugins', 'wp-composer-manager'); ?></option>
                                <option value="theme"><?php echo esc_html__('Themes', 'wp-composer-manager'); ?></option>
                            </select>
                        <?php } ?>
                        <button class="button button-primary" type="submit"><?php echo esc_html__('Search', 'wp-composer-manager'); ?></button>
                    </form>
                    <p class="rwcm-status" role="status" aria-live="polite"></p>
                    <ul class="rwcm-results"></ul>
                    <p><?php echo esc_html__('Choose a version constraint for a compatibility check. Installation is a separate explicit confirmation after the Composer solver succeeds.', 'wp-composer-manager'); ?></p>
                </section>
            <?php } ?>
        </div>
        <?php
    }

    private function label(SearchSource $source): string
    {
        return match ($source) {
            SearchSource::COMPOSER  => __('Composer packages', 'wp-composer-manager'),
            SearchSource::GITHUB    => __('GitHub repositories', 'wp-composer-manager'),
            SearchSource::WORDPRESS => __('WordPress packages', 'wp-composer-manager'),
        };
    }

    private function description(SearchSource $source): string
    {
        return match ($source) {
            SearchSource::COMPOSER  => __('Search general PHP packages published on Packagist.', 'wp-composer-manager'),
            SearchSource::GITHUB    => __('Search public PHP repositories on GitHub. Private repositories can be added by HTTPS URL when Composer credentials are configured.', 'wp-composer-manager'),
            SearchSource::WORDPRESS => __('Search plugins and themes from WordPress.org; selected packages are managed through WPackagist and Composer.', 'wp-composer-manager'),
        };
    }

    private function siteRoot(): string
    {
        $coreRoot = untrailingslashit(ABSPATH);

        return basename($coreRoot) === 'wp' ? dirname($coreRoot) : $coreRoot;
    }
}
