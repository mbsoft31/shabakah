<?php

namespace Shabakah\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Shabakah\Application\Services\SearchService   search()
 * @method static \Shabakah\Application\Services\GraphService    graph()
 * @method static \Shabakah\Application\Services\LabelingService labeling()
 */
class Shabakah extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'shabakah';
    }
}
