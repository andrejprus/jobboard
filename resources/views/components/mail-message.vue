<script setup>
defineProps(['verification', 'category', 'title', 'copyright', 'signOff', 'help', 'actionUrl', 'displayableActionUrl']);
</script>

<template>
  <template v-if="mailText()">
    {{ appName() }}: {{ appUrl() }}{{ '\n' }}
    <template v-if="category">{{ category }}{{ '\n' }}</template>
    {{ title }}{{ '\n' }}
    <slot />
    <template v-if="signOff">{{ signOff }}{{ '\n' }}{{ appName() }}{{ '\n' }}</template>
    <template v-if="help">
      {{ help }}{{ '\n' }}
      <MailActionLink :url="actionUrl" :label="displayableActionUrl" />
    </template>
    {{ copyright }}
  </template>
  <html v-else :lang="languageTag(appLocale())" :dir="direction(appLocale())">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <meta name="color-scheme" content="only light">
      <title>{{ title }} · {{ appName() }}</title>
      <component is="style">{{ documentStyles('mail') }}</component>
    </head>
    <body :class="category ? 'activation-mail' : null">
      <table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
        <tbody>
          <tr>
            <td align="center">
              <table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
                <tbody>
                  <tr><td class="header"><MailActionLink :url="appUrl()" :label="appName()" kind="brand" /></td></tr>
                  <tr>
                    <td class="body" width="100%">
                      <table class="inner-body" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation">
                        <tbody>
                          <tr>
                            <td class="content-cell">
                              <p v-if="verification" class="mail-identity"><LucideIcon name="mail" :size="22" /> {{ category }}</p>
                              <p v-else-if="category" class="mail-category"><span>{{ category }}</span></p>
                              <h1 :class="verification ? 'mail-heading' : null">{{ title }}</h1>
                              <slot />
                              <p v-if="signOff" :class="verification ? 'mail-signature' : null">{{ signOff }}<br>{{ appName() }}</p>
                              <table v-if="help" class="subcopy" width="100%" cellpadding="0" cellspacing="0" role="presentation">
                                <tbody>
                                  <tr>
                                    <td>
                                      <p>{{ help }}</p>
                                      <MailActionLink :url="actionUrl" :label="displayableActionUrl" />
                                    </td>
                                  </tr>
                                </tbody>
                              </table>
                            </td>
                          </tr>
                        </tbody>
                      </table>
                    </td>
                  </tr>
                  <tr>
                    <td>
                      <table class="footer" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation">
                        <tbody><tr><td class="content-cell" align="center"><p>{{ copyright }}</p></td></tr></tbody>
                      </table>
                    </td>
                  </tr>
                </tbody>
              </table>
            </td>
          </tr>
        </tbody>
      </table>
    </body>
  </html>
</template>
