<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;

/**
 * What PHP, `vendor`, Composer's scripts and the users of an `@api` call: dead-code-detector's
 * builtin, vendor, composer, streamWrapper and apiPhpDoc providers.
 */
final readonly class Libraries implements Framework
{
    private const array STREAM_WRAPPER = ['dir_closedir', 'dir_opendir', 'dir_readdir', 'dir_rewinddir', 'mkdir', 'rename', 'rmdir', 'stream_cast', 'stream_close', 'stream_eof', 'stream_flush', 'stream_lock', 'stream_metadata', 'stream_open', 'stream_read', 'stream_seek', 'stream_set_option', 'stream_stat', 'stream_tell', 'stream_truncate', 'stream_write', 'unlink', 'url_stat'];

    public function __construct(
        private Settings $settings,
    ) {
    }

    public function mark(Roots $roots): void
    {
        $project = $roots->project;
        foreach (array_keys($project->classes) as $class) {
            $this->markOverrides($roots, $class);
            if ($this->isOn('streamWrapper') && isset($project->methods[$class]['stream_open'])) {
                foreach (self::STREAM_WRAPPER as $method) {
                    $roots->method($class, $method);
                }
            }
        }
        $composer = $this->settings->composerJson ?? 'composer.json';
        if ($this->isOn('composer') && is_file($composer)) {
            $this->markScripts($roots, (string) file_get_contents($composer));
        }
    }

    private function markOverrides(Roots $roots, string $class): void
    {
        $project = $roots->project;
        $methods = $project->all(MemberKind::Method, $class);
        $constants = $project->all(MemberKind::Constant, $class);
        $properties = $project->all(MemberKind::Read, $class);
        foreach ($project->lineage($class) as $ancestor) {
            $foreign = $project->foreign[$ancestor] ?? null;
            if (null === $foreign) {
                if ($this->isOn('apiPhpDoc')) {
                    $this->markApi($roots, $class, $ancestor);
                }

                continue;
            }
            $builtin = $foreign->flags->contains(MetadataFlags::BUILTIN);
            if (!$this->isOn($builtin ? 'builtin' : 'vendor')) {
                continue;
            }
            foreach (array_intersect(array_keys($methods), $foreign->methods) as $method) {
                // PHP does not build the project's objects.
                if (!$builtin || '__construct' !== $method) {
                    $roots->method($class, $method);
                }
            }
            foreach (array_intersect(array_keys($constants), $foreign->constants) as $constant) {
                $roots->constant($class, $constant);
            }
            foreach (array_intersect(array_keys($properties), $foreign->properties) as $property) {
                $roots->property($class, $property);
            }
        }
    }

    /** A member an ancestor documents as `@api`, itself or as a whole. */
    private function markApi(Roots $roots, string $class, string $ancestor): void
    {
        $project = $roots->project;
        $all = true === ($project->classes[$ancestor] ?? null)?->flags->contains(MetadataFlags::API);
        foreach ([[MemberKind::Method, $project->methods], [MemberKind::Constant, $project->constants], [MemberKind::EnumCase, $project->cases], [MemberKind::Read, $project->properties], [MemberKind::Write, $project->properties]] as [$kind, $members]) {
            foreach ($members[$ancestor] ?? [] as $name => $member) {
                if ($all || $member->flags->contains(MetadataFlags::API)) {
                    $roots->add($kind, $class, $name);
                }
            }
        }
    }

    private function markScripts(Roots $roots, string $composer): void
    {
        /** @var array{scripts?: array<string, string|list<string>>} $json */
        $json = json_decode($composer, true) ?? [];
        foreach ($json['scripts'] ?? [] as $scripts) {
            foreach ((array) $scripts as $script) {
                if (1 === preg_match('/^\\\\?([\w\\\\]+)::(\w+)$/', $script, $match)) {
                    $roots->method($match[1], $match[2]);
                }
            }
        }
    }

    private function isOn(string $provider): bool
    {
        return $this->settings->providers[$provider] ?? true;
    }
}
