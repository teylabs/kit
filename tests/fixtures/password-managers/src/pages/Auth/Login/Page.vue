<template>
    <!-- A credential page: only a kit field with a login token and no credential is read here. -->
    <Input id="email" name="email" type="email" credential="username" />
    <input id="raw-password" type="password" name="password" autocomplete="current-password" />
    <PasswordInput id="stale-password" name="password" autocomplete="current-password" />
    <Input id="stale-email" name="email" type="email" autocomplete="email" />
</template>
