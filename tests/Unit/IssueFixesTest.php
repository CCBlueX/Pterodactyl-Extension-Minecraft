<?php

declare(strict_types=1);

namespace Minecraft\Tests\Unit;

use Minecraft\MinecraftProvider;
use Minecraft\Query\ServerStatus;
use PHPUnit\Framework\TestCase;

final class IssueFixesTest extends TestCase
{
    public function test_default_item_icon_templates_match_validation_pattern(): void
    {
        foreach (MinecraftProvider::ITEM_ICONS as $url) {
            $this->assertMatchesRegularExpression(MinecraftProvider::ITEM_ICON_URL_PATTERN, $url);
            $this->assertLessThanOrEqual(255, mb_strlen($url));
        }

        $this->assertContains('required', MinecraftProvider::ITEM_ICON_RULES);
        $this->assertContains('string', MinecraftProvider::ITEM_ICON_RULES);
        $this->assertContains('max:255', MinecraftProvider::ITEM_ICON_RULES);
        $this->assertNotContains('url', MinecraftProvider::ITEM_ICON_RULES);
    }

    public function test_item_icon_pattern_accepts_templates_and_rejects_invalid_urls(): void
    {
        $valid = [
            'https://mc.nerothe.com/img/1.21.11/minecraft_{name}.png',
            'http://localhost:8080/icons/{name}.png',
            'https://cdn.example.com/items/{name}.webp?v=1',
            'http://[::1]:8080/{name}.png',
        ];

        foreach ($valid as $url) {
            $this->assertMatchesRegularExpression(MinecraftProvider::ITEM_ICON_URL_PATTERN, $url);
        }

        $invalid = [
            '',
            'not-a-url',
            'ftp://example.com/{name}.png',
            'javascript:alert(1)',
            'https://',
            'https://example.com/has space/{name}.png',
            '/relative/{name}.png',
        ];

        foreach ($invalid as $url) {
            $this->assertDoesNotMatchRegularExpression(MinecraftProvider::ITEM_ICON_URL_PATTERN, $url);
        }
    }

    public function test_host_candidates_prefers_query_host_override(): void
    {
        $this->assertSame(
            ['custom.internal'],
            ServerStatus::hostCandidates(' custom.internal ', 'play.example.com', '10.0.0.5', 'node1.example.com'),
        );
    }

    public function test_host_candidates_falls_back_to_node_fqdn_for_wildcards(): void
    {
        $this->assertSame(
            ['node1.example.com'],
            ServerStatus::hostCandidates('', null, '0.0.0.0', 'node1.example.com'),
        );

        $this->assertSame(
            ['node1.example.com'],
            ServerStatus::hostCandidates('', null, '::', 'node1.example.com'),
        );
    }

    public function test_host_candidates_includes_node_fqdn_after_allocation_ip_or_alias(): void
    {
        $this->assertSame(
            ['192.168.1.50', 'node1.example.com'],
            ServerStatus::hostCandidates('', null, '192.168.1.50', 'node1.example.com'),
        );

        $this->assertSame(
            ['play.example.com', 'node1.example.com'],
            ServerStatus::hostCandidates('', 'play.example.com', '0.0.0.0', 'node1.example.com'),
        );

        $this->assertSame(
            ['play.example.com', 'node1.example.com', '10.0.0.5'],
            ServerStatus::hostCandidates('', 'play.example.com', '10.0.0.5', 'node1.example.com'),
        );
    }

    public function test_host_candidates_deduplicates_case_insensitively(): void
    {
        $this->assertSame(
            ['node1.example.com'],
            ServerStatus::hostCandidates('', 'node1.example.com', '0.0.0.0', 'NODE1.EXAMPLE.COM'),
        );

        $this->assertSame(
            ['203.0.113.5'],
            ServerStatus::hostCandidates('', null, '203.0.113.5', '203.0.113.5'),
        );
    }
}
