<?php
/**
 * Gedeelde basis voor de Klantly Breakdance-elementen.
 *
 * Element Studio schrijft elk element met de volledige set static methodes uit;
 * drie elementen zou dat drie keer dezelfde tientallen regels boilerplate maken.
 * Alles wat voor elk Klantly-element hetzelfde is staat daarom hier — een
 * element houdt alleen zijn naam, icoon, controls en template over.
 *
 * Wordt ALLEEN geladen vanuit een element.php, en die worden alleen door
 * Breakdance zelf geladen: `\Breakdance\Elements\Element` bestaat op dat moment
 * gegarandeerd.
 *
 * @package Klantly
 */

namespace KlantlyBreakdance;

defined('ABSPATH') || exit;

abstract class KlantlyElementBase extends \Breakdance\Elements\Element {

    static function tag() {
        return 'div';
    }

    static function tagOptions() {
        return [];
    }

    static function tagControlPath() {
        return false;
    }

    static function category() {
        return 'other';
    }

    static function badge() {
        return false;
    }

    /** Late static binding: elke subklasse levert zijn eigen volledige slug. */
    static function slug() {
        return static::class;
    }

    static function defaultCss() {
        return '';
    }

    static function cssTemplate() {
        return '';
    }

    static function defaultProperties() {
        return false;
    }

    static function defaultChildren() {
        return false;
    }

    static function designControls() {
        return [];
    }

    static function settingsControls() {
        return [];
    }

    /** De widget-scripts worden server-side ge-enqueued, niet als dependency. */
    static function dependencies() {
        return [];
    }

    static function settings() {
        return false;
    }

    static function addPanelRules() {
        return false;
    }

    /** 'final': onze elementen nemen geen kinderen op. */
    static function nestingRule() {
        return ['type' => 'final'];
    }

    static function spacingBars() {
        return false;
    }

    static function attributes() {
        return false;
    }

    static function experimental() {
        return false;
    }

    static function order() {
        return 0;
    }

    static function additionalClasses() {
        return false;
    }

    static function projectManagement() {
        return false;
    }

    static function propertyPathsToSsrElementWhenValueChanges() {
        return false;
    }

    /**
     * De keuzelijst met formulieren en catalogi, uit dezelfde bron als
     * Gutenberg, Elementor en WPBakery.
     */
    protected static function element_items(): array {
        return class_exists('Klantly_Breakdance') ? \Klantly_Breakdance::element_dropdown_items() : [];
    }
}
