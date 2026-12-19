<?php

namespace App\Bootstrap\Http;

enum HealthStatus: string
{
    case Live = 'live';
    case Ready = 'ready';
    case Unavailable = 'unavailable';
}
