<?php

namespace Tests\Unit\Support;

use App\Infrastructure\Cache\CacheKeyBuilder;
use App\Support\Text\Email;
use App\Support\Text\Slug;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    public function test_slugs_match_the_schema_format(): void
    {
        $this->assertSame('dr-ada-hart', Slug::from('Dr. Ada Hart'));
        $this->assertSame('jose-munoz', Slug::from('José Muñoz'));
        $this->assertSame('doctor', Slug::from('!!!'));
        $this->assertLessThanOrEqual(110, strlen(Slug::from(str_repeat('abc ', 100))));
        foreach (['Dr. Ada Hart', 'José Muñoz', '  x  y ', str_repeat('abc ', 100)] as $name) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', Slug::from($name));
        }
    }

    public function test_first_available_slug_appends_a_suffix(): void
    {
        $this->assertSame('anna', Slug::firstAvailable('anna', []));
        $this->assertSame('anna-2', Slug::firstAvailable('anna', ['anna']));
        $this->assertSame('anna-4', Slug::firstAvailable('anna', ['anna', 'anna-2', 'anna-3']));
        $this->assertSame('anna-2', Slug::firstAvailable('anna', ['anna', 'anna-3']));
    }

    public function test_email_normalization(): void
    {
        $this->assertSame('pat@example.com', Email::normalize('  Pat@Example.COM '));
    }

    public function test_cache_keys_escape_their_parts(): void
    {
        $this->assertSame('rl:login:ip:127.0.0.1', CacheKeyBuilder::key('rl', 'login', 'ip', '127.0.0.1'));
        $this->assertSame('idem:u1:a%3Ab', CacheKeyBuilder::key('idem', 'u1', 'a:b'));
    }
}
