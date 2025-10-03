<?php

use Scholarly\Factory\AdapterFactory;

uses()->beforeEach(function () {
    AdapterFactory::make()->reset();
});
