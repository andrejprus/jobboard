import { mount } from '@vue/test-utils';
import { it, expect } from 'vitest';
import ContactView from '@/views/ContactView.vue';
it('probe', async () => {
  const w = mount(ContactView);
  expect(w.text()).toContain('Contact');
});
