<template>
    <div class="sign-in-layout" :class="{ 'sign-in-with-accounts': $slots.accounts }">
        <slot />
        <slot name="accounts" />
    </div>
</template>
