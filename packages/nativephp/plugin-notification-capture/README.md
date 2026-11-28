# NotificationCapture Plugin for NativePHP Mobile

A NativePHP Mobile plugin

## Installation

```bash
composer require nativephp/plugin-notification-capture
```

## Usage

```php
use Nativephp\NotificationCapture\Facades\NotificationCapture;

// Execute functionality
$result = NotificationCapture::execute(['option1' => 'value']);

// Get status
$status = NotificationCapture::getStatus();
```

## Listening for Events

```php
use Livewire\Attributes\On;

#[On('native:Nativephp\NotificationCapture\Events\NotificationCaptureCompleted')]
public function handleNotificationCaptureCompleted($result, $id = null)
{
    // Handle the event
}
```

## License

MIT