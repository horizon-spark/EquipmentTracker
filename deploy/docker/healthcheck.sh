#!/bin/sh

php -r '$socket = @fsockopen("127.0.0.1", 9000, $errno, $errstr, 2); exit($socket === false ? 1 : 0);'
