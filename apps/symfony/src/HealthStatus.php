<?php

namespace App;

enum HealthStatus: string
{
    case Live = 'live';
    case Ready = 'ready';
    case Unavailable = 'unavailable';
}
