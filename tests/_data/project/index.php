<?php

require getenv('AUTOLOAD');
require __DIR__ . '/c3.php';
require_once __DIR__ . '/src/Calculator.php';

echo new Calculator()->add(40, 2);
