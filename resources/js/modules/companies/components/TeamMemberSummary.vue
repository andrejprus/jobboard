<script setup>
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { CompanyMembershipStatus } from '@/generated/enums';

defineProps({ member: Object, roleLabel: Function, statusLabel: Function });
</script>

<template>
    <div class="flex min-w-0 items-center gap-3">
      <UiAvatar :name="member.user.name" :src="member.user.avatar_url" :size="40" decorative />
      <div class="min-w-0 wrap-anywhere">
        <p class="font-semibold">{{ member.user.name }} <span v-if="!member.active" class="ml-1 font-normal text-secondary">({{ statusLabel(member.membership_status ?? CompanyMembershipStatus.Inactive) }})</span></p>
        <p class="text-secondary">{{ roleLabel(member.role) }}{{ member.position ? ` · ${member.position}` : '' }}</p>
        <p v-if="member.department_name" class="text-secondary">{{ member.department_name }}</p>
        <p v-if="member.jobs.length" class="text-muted">{{ member.jobs.map((job) => job.title).join(', ') }}</p>
      </div>
    </div>
</template>
