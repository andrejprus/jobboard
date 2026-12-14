export function accountValues(record) {
    return {
        first_name: record?.first_name ?? '', last_name: record?.last_name ?? '', email: record?.email ?? '',
        role: record?.role ?? 'candidate', preferred_locale: record?.preferred_locale ?? '',
        country_code: record?.country_code ?? null, justification: '',
        profile: { ...record?.profile, preferences: { ...record?.profile?.preferences } },
        contacts: record ? null : {}, initialContacts: {},
    };
}

function changes(values, original = {}) {
    return Object.fromEntries(Object.entries(values)
        .filter(([key, value]) => value !== undefined && JSON.stringify(value) !== JSON.stringify(original[key]))
        .map(([key, value]) => [key, value === '' ? null : value]));
}

export function accountPayload(form, record) {
    const { first_name, last_name, email, role, preferred_locale, country_code, justification } = form;
    const payload = { first_name, last_name, ...changes({ email, preferred_locale, country_code }, record ?? accountValues()) };
    if (!record) Object.assign(payload, { email, role });
    if (justification) payload.justification = justification;
    if (role === 'candidate') {
        const { preferences, ...rest } = form.profile;
        const profile = { ...changes(rest, record?.profile), ...changes(form.contacts ?? {}, form.initialContacts) };
        const selection = changes(preferences, record?.profile?.preferences);
        if (Object.keys(selection).length) profile.preferences = selection;
        if (Object.keys(profile).length) payload.profile = profile;
    }
    return payload;
}

export function reportValues(record) {
    return {
        reporter_id: record?.reporter_id ?? null, target_type: record?.target_type ?? 'job', target_id: record?.target_id ?? null,
        reason: record?.reason ?? 'other', details: record?.details ?? '', status: record?.status ?? 'open',
        priority: record?.priority ?? 'normal', assignee_id: record?.assignee_id ?? null, resolution_note: record?.resolution_note ?? '',
    };
}
