<?php

namespace App;

enum NotificationCommand: string
{
    case Failed = 'failed';
    case Retry = 'retry';
    case Reminders = 'reminders';
    case Publish = 'publish';
    case Consume = 'consume';
    case Work = 'work';
}
