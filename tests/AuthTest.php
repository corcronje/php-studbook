<?php

require_once dirname(__FILE__) . '/../app/Auth.php';

class AuthTest extends PHPUnit_Framework_TestCase
{
    public function testMakePasswordReturnsSaltedHash()
    {
        $credentials = Auth::makePassword('correct horse battery staple');

        $this->assertArrayHasKey('hash', $credentials);
        $this->assertArrayHasKey('salt', $credentials);
        $this->assertNotEquals($credentials['salt'], $credentials['hash']);
        $this->assertTrue(
            Auth::verifyPassword(
                'correct horse battery staple',
                $credentials['salt'],
                $credentials['hash']
            )
        );
    }

    public function testDifferentPasswordsHaveDifferentSalts()
    {
        $first = Auth::makePassword('same password');
        $second = Auth::makePassword('same password');

        $this->assertNotEquals($first['salt'], $second['salt']);
        $this->assertNotEquals($first['hash'], $second['hash']);
    }

    public function testVerifyPasswordRejectsIncorrectPassword()
    {
        $credentials = Auth::makePassword('right password');

        $this->assertFalse(
            Auth::verifyPassword(
                'wrong password',
                $credentials['salt'],
                $credentials['hash']
            )
        );
    }
}
