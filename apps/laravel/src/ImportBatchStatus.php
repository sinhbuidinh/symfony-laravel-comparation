<?php

namespace App;

enum ImportBatchStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Interrupted = 'interrupted';
    case Completed = 'completed';
}
