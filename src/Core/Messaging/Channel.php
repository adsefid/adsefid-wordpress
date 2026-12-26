<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Messaging;

enum Channel: string {
	case Sms       = 'sms';
	case Messenger = 'messenger';
}
