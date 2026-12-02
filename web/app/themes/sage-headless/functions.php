<?php

/*
|--------------------------------------------------------------------------
| Register The Auto Loader
|--------------------------------------------------------------------------
|
| Composer provides a convenient, automatically generated class loader for
| our theme. We will simply require it into the script here so that we
| don't have to worry about manually loading any of our classes later on.
|
*/

if (! file_exists($composer = __DIR__.'/vendor/autoload.php')) {
    wp_die(__('Error locating autoloader. Please run <code>composer install</code>.', 'sage'));
}

require $composer;

/*
|--------------------------------------------------------------------------
| Register The Bootloader
|--------------------------------------------------------------------------
|
| The first thing we will do is schedule a new Acorn application instance
| to boot when WordPress is finished loading the theme. The application
| serves as the "glue" for all the components of Laravel and is
| the IoC container for the system binding all of the various parts.
|
*/

use Roots\Acorn\Application;

Application::configure()
    ->withProviders([
        App\Providers\ThemeServiceProvider::class,
    ])
    ->boot();

/*
|--------------------------------------------------------------------------
| Register Theme Files
|--------------------------------------------------------------------------
|
| The template's own files. Keep this list as it is: site code does not go
| here (see below).
|
*/

collect(['preview-integration', 'setup', 'filters', 'blocks', 'post-title'])
    ->each(function ($file) {
        if (! locate_template($file = "app/{$file}.php", true, true)) {
            wp_die(
                /* translators: %s is replaced with the relative file path */
                sprintf(__('Error locating <code>%s</code> for inclusion.', 'sage'), $file)
            );
        }
    });

/*
|--------------------------------------------------------------------------
| Register Site Files
|--------------------------------------------------------------------------
|
| Everything specific to one site lives in app/site/ and is loaded here
| automatically, in alphabetical order, after the template's files. Hooks,
| GraphQL fields, post types: add a file there instead of editing the
| template's. The template never changes that folder.
|
*/

collect(glob(__DIR__.'/app/site/*.php') ?: [])
    ->sort()
    ->each(fn ($file) => require_once $file);
