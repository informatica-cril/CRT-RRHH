<?php

namespace Tests\Feature;

use App\Support\CentreIp;
use Tests\TestCase;

class CentreCrtTest extends TestCase
{
    public function test_la_xarxa_del_crt_es_reconeix_com_a_centre(): void
    {
        $this->assertSame('CRT', CentreIp::de('192.168.3.25'));
        $this->assertTrue(CentreIp::dins('192.168.3.25'));
        $this->assertFalse(CentreIp::dins('192.168.30.25'));
    }
}
