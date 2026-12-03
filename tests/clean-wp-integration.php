<?php

declare(strict_types=1);

use Rwsite\ComposerManager\Queue\JobRepository;
use Rwsite\ComposerManager\Queue\JobStatus;
use Rwsite\ComposerManager\Queue\JobType;
use Rwsite\ComposerWpEngine\Packages\ComposerClient;
use Rwsite\ComposerWpEngine\Packages\ComposerProject;
use Rwsite\ComposerWpEngine\Process\NativeProcessRunner;

require '/var/www/html/wp-load.php';

$root = '/var/www/html';
$engine = $root . '/wp-content/plugins/wp-composer-manager-plugin/engine/bin/wp-composer';
$runner = new NativeProcessRunner();
global $wpdb;
$jobs = new JobRepository($wpdb);
$job = $jobs->enqueue(JobType::DIAGNOSTIC);
$result = $runner->run([PHP_BINARY, $engine, 'queue:work', '--root=' . $root, '--job=' . $job->id], $root, 30);

if ($result->exitCode !== 0) {
    throw new RuntimeException('CLI worker failed: ' . $result->stderr . $result->stdout);
}

$finished = $jobs->find($job->id);
if ($finished?->status !== JobStatus::SUCCEEDED || ! str_contains($finished->message, 'connected')) {
    throw new RuntimeException('CLI worker did not complete the queued diagnostic task.');
}

$uploads = $root . '/wp-content/uploads';
if (! is_dir($uploads) && ! mkdir($uploads, 0775, true) && ! is_dir($uploads)) {
    throw new RuntimeException('Could not create isolated uploads sentinel directory.');
}
$sentinel = $uploads . '/rwcm-preserve-sentinel.txt';
file_put_contents($sentinel, 'uploads must remain untouched');
$planResult = $runner->run([PHP_BINARY, $engine, 'migration:plan', '--root=' . $root], $root, 30);
$plan = json_decode($planResult->stdout, true, 16, JSON_THROW_ON_ERROR);

if ($planResult->exitCode !== 0 || $plan['status'] !== 'ready') {
    throw new RuntimeException('Clean WordPress migration plan did not pass: ' . $planResult->stdout . $planResult->stderr);
}

if (in_array('wp-content', $plan['mutations'], true) || file_get_contents($sentinel) !== 'uploads must remain untouched') {
    throw new RuntimeException('Migration plan attempted to change or damaged wp-content/uploads.');
}

$manifest = [
    'name'    => 'rwcm/clean-wordpress-test',
    'type'    => 'project',
    'require' => ['php' => '^8.3'],
    'config'  => ['sort-packages' => true],
];
file_put_contents($root . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
$composer = new ComposerClient($runner, ['composer']);
$project = new ComposerProject();
$operation = new Rwsite\ComposerWpEngine\Packages\PackageOperation($composer, $project);
$manifest['require']['php'] = '^99.0';
file_put_contents($root . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
$beforeLock = is_file($root . '/composer.lock') ? file_get_contents($root . '/composer.lock') : null;
$conflict = $operation->plan($root, 'packagist', 'psr/log', '^3.0', '');
if ($conflict->exitCode === 0 || file_get_contents($root . '/composer.json') !== json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) || (is_file($root . '/composer.lock') ? file_get_contents($root . '/composer.lock') : null) !== $beforeLock) {
    throw new RuntimeException('An incompatible dependency plan was not blocked without changing project metadata.');
}
$manifest['require']['php'] = '^8.3';
file_put_contents($root . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
$install = $operation->install($root, 'packagist', 'psr/log', '^3.0', '');
if ($install->exitCode !== 0 || ! is_file($root . '/composer.lock') || ! is_dir($root . '/vendor/psr/log')) {
    throw new RuntimeException('A compatible package could not be installed through the Composer engine.');
}
$updatePlan = $operation->planUpdate($root, 'psr/log');
if ($updatePlan->exitCode !== 0) {
    throw new RuntimeException('The Composer update solver rejected the currently installed compatible package.');
}
$update = $operation->update($root, 'psr/log');
if ($update->exitCode !== 0) {
    throw new RuntimeException('A compatible Composer package could not be updated.');
}
$updatePlanJob = $jobs->enqueue(JobType::PACKAGE_PLAN, [
    'source'         => 'packagist',
    'package_name'   => 'psr/log',
    'constraint'     => '^3.0',
    'repository_url' => '',
    'operation'      => 'update',
]);
$workerResult = $runner->run([PHP_BINARY, $engine, 'queue:work', '--root=' . $root, '--job=' . $updatePlanJob->id], $root, 60);
$checkedUpdate = $jobs->find($updatePlanJob->id);
if ($workerResult->exitCode !== 0 || $checkedUpdate?->status !== JobStatus::SUCCEEDED) {
    throw new RuntimeException('The CLI worker did not pass the direct-package update solver check.');
}
$updateJob = $jobs->enqueue(JobType::PACKAGE_UPDATE, $updatePlanJob->payload);
$workerResult = $runner->run([PHP_BINARY, $engine, 'queue:work', '--root=' . $root, '--job=' . $updateJob->id], $root, 60);
$updated = $jobs->find($updateJob->id);
if ($workerResult->exitCode !== 0 || $updated?->status !== JobStatus::SUCCEEDED) {
    throw new RuntimeException('The CLI worker did not complete the checked package update.');
}
if (file_get_contents($sentinel) !== 'uploads must remain untouched') {
    throw new RuntimeException('A Composer package operation damaged wp-content/uploads.');
}

unlink($sentinel);
echo "Clean WordPress CLI queue, read-only migration plan, dependency rejection, package install, and update passed.\n";
