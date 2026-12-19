<?php

namespace App\Invoice\Domain;

enum InvoiceStatus: string
{
    case Issued = 'ISSUED';
    case Void = 'VOID';
}
