<?php

namespace Tey\Kit;

use RuntimeException;

/**
 * A directory of feature manifests and stubs, with the identity each feature must have.
 *
 * The root holds `blueprint.json` and `<feature>/feature.json`. Pins map a feature id to the sha256
 * identity of its manifest and stubs, in canonical order; basePin is the identity of `blueprint.json`.
 * An external catalog is checked exactly as strictly as this package's own.
 */
final readonly class Catalog
{
    /** Selectable features in canonical order, with the pinned identity of each feature's manifest and stubs. */
    private const FEATURES = [
        'core' => 'sha256:be2d3b7d98d30f8c651f17326741f87511110102b8582717d12a70a575fd92a6',
        'workspaces' => 'sha256:45e2aa2f955670e9faede4a51c3d016d76c2f27d470dab95399793a3f64f75b2',
        'access' => 'sha256:98af2e26dd12f50c7e65dcf10e9692afdbc611248571e12d379e0cc7405a2de6',
        'settings' => 'sha256:bd1f76053327f030a193d8b39e8182ee5d805f25e56abf6e8d086c83699a8057',
        'shell' => 'sha256:755f910333d53294b978c2d7827af8501126d98d02e1b5abad4e9f4428ff5e61',
        'session-ui' => 'sha256:486dbb4fbc749c7b4c62b8af70d532ba5e4ddb307351127747dabfb30b55d0c0',
        'workspace-ui' => 'sha256:baa551ae5760a3b172b29c36a988a31eb3b33438cc270d294545e85f219827b1',
        'mcp' => 'sha256:a1f292e1300c1705e139af4eaae2e9af30199761e94422fe80972a1495d18f77',
        'notes' => 'sha256:9c1c18a6c967b6059b7281d803fae1fcd7614ddbabcf07974cd0f9f69c3ebe65',
        'finalize' => 'sha256:2816f9f5d8cd1999c056c37dbd01ef7f9610185d2c97eb7caba67747abc26150',
        'deliver' => 'sha256:261e32989010829837938a479b88fc0dcb29385b69450898b2b2d2fb9483b6ea',
        'early-access' => 'sha256:1331a3f657217770514b07bbaaf6854ed27b1abfe1f8eb42d041c8182b784634',
    ];

    private const BASE = 'sha256:a46257db09ec2a76faadbd2e6b7d6d8282f62c6477a459a5f7a6fd99a3925b47';

    /** @param array<string, string> $pins */
    private function __construct(public string $root, public array $pins, public ?string $basePin) {}

    /** @param array<string, string> $pins feature id => sha256 identity */
    public static function at(string $root, array $pins, string $basePin): self
    {
        $resolved = is_link($root) ? false : realpath($root);
        if ($resolved === false || ! is_dir($resolved)) {
            throw new RuntimeException('Missing or linked catalog root.');
        }
        if ($pins === []) {
            throw new RuntimeException('A catalog pins at least one feature.');
        }
        foreach ($pins as $id => $pin) {
            if (! is_string($id) || ! preg_match('/\A[a-z0-9]+(-[a-z0-9]+)*\z/', $id)) {
                throw new RuntimeException('Invalid catalog feature id.');
            }
            if (! is_string($pin) || ! preg_match('/\Asha256:[0-9a-f]{64}\z/', $pin)) {
                throw new RuntimeException('Invalid catalog pin for feature: '.$id);
            }
        }
        if (! preg_match('/\Asha256:[0-9a-f]{64}\z/', $basePin)) {
            throw new RuntimeException('Invalid catalog base pin.');
        }

        return new self($resolved, $pins, $basePin);
    }

    /**
     * This package's own catalog: the starter features (docs/catalog.md). The v0.1 foundation and
     * defaults features are a test fixture (tests/fixtures/v01), not part of it.
     */
    public static function package(): self
    {
        return new self(dirname(__DIR__).'/resources/features', self::FEATURES, self::BASE);
    }

    /** @return list<string> Feature ids in canonical order. */
    public function featureIds(): array
    {
        return array_keys($this->pins);
    }

    public function directory(string $id): string
    {
        if (! isset($this->pins[$id])) {
            throw new RuntimeException('Unknown feature: '.$id);
        }

        return $this->root.'/'.$id;
    }
}
