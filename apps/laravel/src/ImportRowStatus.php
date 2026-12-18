<?php

namespace App;

enum ImportRowStatus: string
{
    case Pending = 'pending';
    case Success = 'success';
    case Failed = 'failed';
}
