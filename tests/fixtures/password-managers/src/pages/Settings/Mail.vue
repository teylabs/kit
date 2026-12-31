<script setup lang="ts">
// Script text is not markup: '<input type="password">' here is never read.
const sample = '<input type="password" name="password">';
</script>
<template>
    <!-- <input type="password" name="commented-out"> -->
    <Input id="smtp-host" name="host" />
    <Input id="smtp-user" name="username" credential="username" />
    <PasswordInput id="smtp-pass" name="smtp_password" secret />
    <PasswordInput id="confirm" name="password" credential="current-password" />
    <input id="raw-pass" :type="shown ? 'text' : 'password'" name="password" />
    <input id="raw-key" name="api_key" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore />
    <input id="raw-email" type="email" name="invite" />
    <input id="raw-bound" v-bind="PASSWORD_MANAGER_IGNORE" name="token" autocomplete="off" />
    <Input id="typed-pass" type="password" name="pass_phrase" />
    <textarea id="notes" name="notes" :placeholder="count > 1 ? 'Notes' : 'A note'"></textarea>
    <input id="after-gt" name="webhook_token" />
    <Input id="old-user" name="smtp_login" autocomplete="username" />
</template>
