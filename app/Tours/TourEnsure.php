<?php

namespace App\Tours;

/**
 * Named preconditions recognised by resources/js/tours.js.
 *
 * Handlers must open UI without .click() on a step that uses advanceOn('click')
 * for the same control — that double-advances and skips the following step.
 */
final class TourEnsure
{
    public const UserMenuOpen = 'user-menu-open';

    public const HelpModalOpen = 'help-modal-open';

    public const RespondMenuOpen = 'respond-menu-open';
}
