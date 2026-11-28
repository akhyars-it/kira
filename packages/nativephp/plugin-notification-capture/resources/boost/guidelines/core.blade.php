## nativephp/plugin-notification-capture

A NativePHP Mobile plugin

### Installation

```bash
composer require nativephp/plugin-notification-capture
```

### PHP Usage (Livewire/Blade)

Use the `NotificationCapture` facade:

@verbatim
<code-snippet name="Using NotificationCapture Facade" lang="php">
use Nativephp\NotificationCapture\Facades\NotificationCapture;

// Execute the plugin functionality
$result = NotificationCapture::execute(['option1' => 'value']);

// Get the current status
$status = NotificationCapture::getStatus();
</code-snippet>
@endverbatim

### Available Methods

- `NotificationCapture::execute()`: Execute the plugin functionality
- `NotificationCapture::getStatus()`: Get the current status

### Events

- `NotificationCaptureCompleted`: Listen with `#[OnNative(NotificationCaptureCompleted::class)]`

@verbatim
<code-snippet name="Listening for NotificationCapture Events" lang="php">
use Native\Mobile\Attributes\OnNative;
use Nativephp\NotificationCapture\Events\NotificationCaptureCompleted;

#[OnNative(NotificationCaptureCompleted::class)]
public function handleNotificationCaptureCompleted($result, $id = null)
{
    // Handle the event
}
</code-snippet>
@endverbatim

### JavaScript Usage (Vue/React/Inertia)

@verbatim
<code-snippet name="Using NotificationCapture in JavaScript" lang="javascript">
import { notificationCapture } from '@nativephp/plugin-notification-capture';

// Execute the plugin functionality
const result = await notificationCapture.execute({ option1: 'value' });

// Get the current status
const status = await notificationCapture.getStatus();
</code-snippet>
@endverbatim

### Security

`unserialize()` runs the code of whatever classes its bytes name. If this plugin caches or
persists a serialized PHP value that a later request could read back, sign or encrypt it with
the app key (`app('encrypter')->getKey()`) on write and verify or decrypt it before you
unserialize — then drop anything whose signature or shape does not match. Prefer JSON for
data that does not need PHP objects.