<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// One channel per user instead of one per mailbox: who gets a message is decided when it is sent, so somebody
// removed from a mailbox stops hearing about it at once, even with the page still open.
Broadcast::channel('inbox.{id}', fn (User $user, int $id) => $user->id === $id && $user->can('view_inbox') && ! $user->mustSetUpTwoFactor());
