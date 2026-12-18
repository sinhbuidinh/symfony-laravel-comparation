<?php

namespace App;

enum InvoiceStatus: string
{
    case Issued = 'ISSUED';
    case Void = 'VOID';
}
