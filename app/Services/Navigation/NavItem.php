<?php

namespace App\Services\Navigation;

/**
 * One sidebar destination. Visibility is decided by NavigationBuilder from
 * the permission, entitlement and branch requirement declared here.
 */
final readonly class NavItem
{
    /**
     * @param  string  $path  Absolute path, or a path relative to /branches/{id} when $requiresBranch is true.
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $path,
        public string $icon,
        public ?string $permission = null,
        public ?string $entitlement = null,
        public bool $requiresBranch = false,
        public bool $platformOnly = false,
    ) {}
}
