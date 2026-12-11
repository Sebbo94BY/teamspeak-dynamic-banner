<?php

namespace Tests\Unit\Support;

use App\Support\BannerRenderScope;
use PHPUnit\Framework\TestCase;

class BannerRenderScopeTest extends TestCase
{
    private BannerRenderScope $renderScope;

    protected function setUp(): void
    {
        $this->renderScope = new BannerRenderScope;
    }

    public function test_time_and_server_variables_are_shared(): void
    {
        $analysis = $this->renderScope->analyze([
            'Time: %CURRENT_TIME_EUROPE_BERLIN_HI%',
            'Online: %VIRTUALSERVER_CLIENTSONLINE%',
            'Ping: %CONNECTION_PING%',
            'Group members: %SERVERGROUP_6_MEMBER_ONLINE_COUNT%',
            'Stream: %TWITCH_STREAM_STATUS%',
        ]);

        $this->assertSame(BannerRenderScope::SHARED, $analysis['scope']);
        $this->assertTrue($analysis['has_variables']);
        $this->assertSame([
            'CONNECTION_PING',
            'CURRENT_TIME_EUROPE_BERLIN_HI',
            'SERVERGROUP_6_MEMBER_ONLINE_COUNT',
            'TWITCH_STREAM_STATUS',
            'VIRTUALSERVER_CLIENTSONLINE',
        ], $analysis['variables']);
    }

    public function test_client_variables_inside_nested_expressions_are_client_specific(): void
    {
        $analysis = $this->renderScope->analyze([
            '$if(%CLIENT_IS_AWAY% == 1, "Away", $default(%CLIENT_NICKNAME%, "Visitor"))',
            '$(%VIRTUALSERVER_CLIENTSONLINE% - %CLIENT_DATABASE_ID%)',
        ]);

        $this->assertSame(BannerRenderScope::CLIENT, $analysis['scope']);
        $this->assertSame([
            'CLIENT_DATABASE_ID',
            'CLIENT_IS_AWAY',
            'CLIENT_NICKNAME',
            'VIRTUALSERVER_CLIENTSONLINE',
        ], $analysis['variables']);
    }

    public function test_unknown_variables_are_client_specific(): void
    {
        $this->assertSame(BannerRenderScope::CLIENT, $this->renderScope->determine(['Value: %FUTURE_VARIABLE%']));
    }

    public function test_text_without_variables_is_shared(): void
    {
        $analysis = $this->renderScope->analyze(['Welcome to the server', null]);

        $this->assertSame(BannerRenderScope::SHARED, $analysis['scope']);
        $this->assertFalse($analysis['has_variables']);
        $this->assertSame([], $analysis['variables']);
    }
}
