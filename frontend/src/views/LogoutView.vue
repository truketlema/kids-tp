<template>
  <main aria-label="Signing out"></main>
</template>

<script setup>
import { useSignOut } from '../composables/useSignOut.js'

const { signOut } = useSignOut()
signOut()
</script>
