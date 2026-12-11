# Реестр компонентов Vue

Инвентаризация всех файлов Vue в `resources/js`. Тип отражает исходный файл. Пригодность, свойства, события, состояния и доступность проверяются под конкретный сценарий. Общие элементы используют [дизайн-систему](../design-system/README.md), формы и иконки проекта.

| Компонент | Каталог | Ответственность | Исходник | Прямой маршрут |
| --- | --- | --- | --- | --- |
| [App.vue](../../resources/js/App.vue) | — | Модульный | JavaScript или шаблон | — |
| [ApplicationCoverLetter.vue](../../resources/js/components/applications/ApplicationCoverLetter.vue) | `components/applications` | Общий | TypeScript | — |
| [ApplicationResumePicker.vue](../../resources/js/components/applications/ApplicationResumePicker.vue) | `components/applications` | Общий | TypeScript | — |
| [ApplicationScreeningQuestions.vue](../../resources/js/components/applications/ApplicationScreeningQuestions.vue) | `components/applications` | Общий | TypeScript | — |
| [CandidateApplicationDetails.vue](../../resources/js/components/applications/CandidateApplicationDetails.vue) | `components/applications` | Общий | JavaScript или шаблон | — |
| [CandidateOfferPanel.vue](../../resources/js/components/applications/CandidateOfferPanel.vue) | `components/applications` | Общий | JavaScript или шаблон | — |
| [JobApplicationDialog.vue](../../resources/js/components/applications/JobApplicationDialog.vue) | `components/applications` | Общий | TypeScript | — |
| [OfferPanel.vue](../../resources/js/components/applications/OfferPanel.vue) | `components/applications` | Общий | JavaScript или шаблон | — |
| [OfferVersions.vue](../../resources/js/components/applications/OfferVersions.vue) | `components/applications` | Общий | TypeScript | — |
| [CandidateCard.vue](../../resources/js/components/candidates/CandidateCard.vue) | `components/candidates` | Общий | TypeScript | — |
| [CandidateFields.vue](../../resources/js/components/candidates/CandidateFields.vue) | `components/candidates` | Общий | JavaScript или шаблон | — |
| [CandidateSummary.vue](../../resources/js/components/candidates/CandidateSummary.vue) | `components/candidates` | Общий | JavaScript или шаблон | — |
| [EditorFields.vue](../../resources/js/components/candidates/EditorFields.vue) | `components/candidates` | Общий | JavaScript или шаблон | — |
| [ProfileEvidenceSelect.vue](../../resources/js/components/candidates/ProfileEvidenceSelect.vue) | `components/candidates` | Общий | TypeScript | — |
| [UiChart.vue](../../resources/js/components/charts/UiChart.vue) | `components/charts` | Общий | JavaScript или шаблон | — |
| [UiStatCard.vue](../../resources/js/components/charts/UiStatCard.vue) | `components/charts` | Общий | JavaScript или шаблон | — |
| [CompanyMediaEditor.vue](../../resources/js/components/companies/CompanyMediaEditor.vue) | `components/companies` | Общий | JavaScript или шаблон | — |
| [VerificationDocuments.vue](../../resources/js/components/companies/VerificationDocuments.vue) | `components/companies` | Общий | JavaScript или шаблон | — |
| [CandidateActivityMetrics.vue](../../resources/js/components/dashboard/CandidateActivityMetrics.vue) | `components/dashboard` | Общий | JavaScript или шаблон | — |
| [CandidateRecentApplications.vue](../../resources/js/components/dashboard/CandidateRecentApplications.vue) | `components/dashboard` | Общий | TypeScript | — |
| [CandidateSavedSearches.vue](../../resources/js/components/dashboard/CandidateSavedSearches.vue) | `components/dashboard` | Общий | TypeScript | — |
| [MetricBreakdown.vue](../../resources/js/components/dashboard/MetricBreakdown.vue) | `components/dashboard` | Общий | JavaScript или шаблон | — |
| [FileIcon.vue](../../resources/js/components/data-display/FileIcon.vue) | `components/data-display` | Общий | TypeScript | — |
| [MediaGallery.vue](../../resources/js/components/data-display/MediaGallery.vue) | `components/data-display` | Общий | TypeScript | — |
| [RichTextContent.vue](../../resources/js/components/data-display/RichTextContent.vue) | `components/data-display` | Общий | JavaScript или шаблон | — |
| [RichTextNode.vue](../../resources/js/components/data-display/RichTextNode.vue) | `components/data-display` | Общий | JavaScript или шаблон | — |
| [UiAvatar.vue](../../resources/js/components/data-display/UiAvatar.vue) | `components/data-display` | Общий | TypeScript | — |
| [UiBadge.vue](../../resources/js/components/data-display/UiBadge.vue) | `components/data-display` | Общий | JavaScript или шаблон | — |
| [UiCalendar.vue](../../resources/js/components/data-display/UiCalendar.vue) | `components/data-display` | Общий | JavaScript или шаблон | — |
| [UiCountryFlag.vue](../../resources/js/components/data-display/UiCountryFlag.vue) | `components/data-display` | Общий | TypeScript | — |
| [UiDescriptionList.vue](../../resources/js/components/data-display/UiDescriptionList.vue) | `components/data-display` | Общий | TypeScript | — |
| [UiFlagLabel.vue](../../resources/js/components/data-display/UiFlagLabel.vue) | `components/data-display` | Общий | TypeScript | — |
| [UiImage.vue](../../resources/js/components/data-display/UiImage.vue) | `components/data-display` | Общий | JavaScript или шаблон | — |
| [UiKanbanBoard.vue](../../resources/js/components/data-display/UiKanbanBoard.vue) | `components/data-display` | Общий | JavaScript или шаблон | — |
| [UiStatusBadge.vue](../../resources/js/components/data-display/UiStatusBadge.vue) | `components/data-display` | Общий | JavaScript или шаблон | — |
| [UiTimeline.vue](../../resources/js/components/data-display/UiTimeline.vue) | `components/data-display` | Общий | JavaScript или шаблон | — |
| [AuthFeedback.vue](../../resources/js/components/feedback/AuthFeedback.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [FlashNotice.vue](../../resources/js/components/feedback/FlashNotice.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [OfflineBanner.vue](../../resources/js/components/feedback/OfflineBanner.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [OperationNotice.vue](../../resources/js/components/feedback/OperationNotice.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [ReportContent.vue](../../resources/js/components/feedback/ReportContent.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [StateBlock.vue](../../resources/js/components/feedback/StateBlock.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [StateIllustration.vue](../../resources/js/components/feedback/StateIllustration.vue) | `components/feedback` | Общий | TypeScript | — |
| [UiAlert.vue](../../resources/js/components/feedback/UiAlert.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [UiEmptyState.vue](../../resources/js/components/feedback/UiEmptyState.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [UiErrorState.vue](../../resources/js/components/feedback/UiErrorState.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [UiLoadingState.vue](../../resources/js/components/feedback/UiLoadingState.vue) | `components/feedback` | Общий | TypeScript | — |
| [UiProgress.vue](../../resources/js/components/feedback/UiProgress.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [UiSkeleton.vue](../../resources/js/components/feedback/UiSkeleton.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [UiSpinner.vue](../../resources/js/components/feedback/UiSpinner.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [UiToast.vue](../../resources/js/components/feedback/UiToast.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [WorkspaceStatus.vue](../../resources/js/components/feedback/WorkspaceStatus.vue) | `components/feedback` | Общий | JavaScript или шаблон | — |
| [EnumSelect.vue](../../resources/js/components/forms/EnumSelect.vue) | `components/forms` | Общий | TypeScript | — |
| [FormCheckbox.vue](../../resources/js/components/forms/FormCheckbox.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormClearButton.vue](../../resources/js/components/forms/FormClearButton.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormCombobox.vue](../../resources/js/components/forms/FormCombobox.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormContactActions.vue](../../resources/js/components/forms/FormContactActions.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormCopyAction.vue](../../resources/js/components/forms/FormCopyAction.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormCurrencyInput.vue](../../resources/js/components/forms/FormCurrencyInput.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormDatePicker.vue](../../resources/js/components/forms/FormDatePicker.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormDateRangePicker.vue](../../resources/js/components/forms/FormDateRangePicker.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormDescription.vue](../../resources/js/components/forms/FormDescription.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormEmailInput.vue](../../resources/js/components/forms/FormEmailInput.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormError.vue](../../resources/js/components/forms/FormError.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormErrorSummary.vue](../../resources/js/components/forms/FormErrorSummary.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormField.vue](../../resources/js/components/forms/FormField.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormFileUpload.vue](../../resources/js/components/forms/FormFileUpload.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormIdentifierInput.vue](../../resources/js/components/forms/FormIdentifierInput.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormImageEditor.vue](../../resources/js/components/forms/FormImageEditor.vue) | `components/forms` | Общий | TypeScript | — |
| [FormImageUpload.vue](../../resources/js/components/forms/FormImageUpload.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormInput.vue](../../resources/js/components/forms/FormInput.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormLabel.vue](../../resources/js/components/forms/FormLabel.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormLanguageSelect.vue](../../resources/js/components/forms/FormLanguageSelect.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormLocationSelect.vue](../../resources/js/components/forms/FormLocationSelect.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormMultiSelect.vue](../../resources/js/components/forms/FormMultiSelect.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormNumberInput.vue](../../resources/js/components/forms/FormNumberInput.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormPasswordInput.vue](../../resources/js/components/forms/FormPasswordInput.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormPhoneCountries.vue](../../resources/js/components/forms/FormPhoneCountries.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormPhoneInput.vue](../../resources/js/components/forms/FormPhoneInput.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormRadioGroup.vue](../../resources/js/components/forms/FormRadioGroup.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormRichTextEditor.vue](../../resources/js/components/forms/FormRichTextEditor.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormSalaryRange.vue](../../resources/js/components/forms/FormSalaryRange.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormSearchInput.vue](../../resources/js/components/forms/FormSearchInput.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormSelect.vue](../../resources/js/components/forms/FormSelect.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormSkillsSelect.vue](../../resources/js/components/forms/FormSkillsSelect.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormStepper.vue](../../resources/js/components/forms/FormStepper.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormSwitch.vue](../../resources/js/components/forms/FormSwitch.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormTagInput.vue](../../resources/js/components/forms/FormTagInput.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormTextList.vue](../../resources/js/components/forms/FormTextList.vue) | `components/forms` | Общий | TypeScript | — |
| [FormTextarea.vue](../../resources/js/components/forms/FormTextarea.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [FormTimePicker.vue](../../resources/js/components/forms/FormTimePicker.vue) | `components/forms` | Общий | JavaScript или шаблон | — |
| [InputActionButton.vue](../../resources/js/components/forms/InputActionButton.vue) | `components/forms` | Общий | TypeScript | — |
| [InputGroup.vue](../../resources/js/components/forms/InputGroup.vue) | `components/forms` | Общий | TypeScript | — |
| [InputSelections.vue](../../resources/js/components/forms/InputSelections.vue) | `components/forms` | Общий | TypeScript | — |
| [IconPicker.vue](../../resources/js/components/icon-picker/IconPicker.vue) | `components/icon-picker` | Общий | TypeScript | — |
| [UiIcon.vue](../../resources/js/components/icons/UiIcon.vue) | `components/icons` | Общий | TypeScript | — |
| [JobCard.vue](../../resources/js/components/jobs/JobCard.vue) | `components/jobs` | Общий | TypeScript | — |
| [JobDetailContent.vue](../../resources/js/components/jobs/JobDetailContent.vue) | `components/jobs` | Общий | TypeScript | — |
| [JobField.vue](../../resources/js/components/jobs/JobField.vue) | `components/jobs` | Общий | JavaScript или шаблон | — |
| [JobHeader.vue](../../resources/js/components/jobs/JobHeader.vue) | `components/jobs` | Общий | TypeScript | — |
| [JobList.vue](../../resources/js/components/jobs/JobList.vue) | `components/jobs` | Общий | TypeScript | — |
| [JobListSkeleton.vue](../../resources/js/components/jobs/JobListSkeleton.vue) | `components/jobs` | Общий | TypeScript | — |
| [JobSalary.vue](../../resources/js/components/jobs/JobSalary.vue) | `components/jobs` | Общий | TypeScript | — |
| [JobSearchCatalog.vue](../../resources/js/components/jobs/JobSearchCatalog.vue) | `components/jobs` | Общий | TypeScript | — |
| [JobSearchEmptyState.vue](../../resources/js/components/jobs/JobSearchEmptyState.vue) | `components/jobs` | Общий | TypeScript | — |
| [AdminLayout.vue](../../resources/js/components/layouts/AdminLayout.vue) | `components/layouts` | Макет | JavaScript или шаблон | — |
| [CandidateLayout.vue](../../resources/js/components/layouts/CandidateLayout.vue) | `components/layouts` | Макет | JavaScript или шаблон | — |
| [EmployerLayout.vue](../../resources/js/components/layouts/EmployerLayout.vue) | `components/layouts` | Макет | JavaScript или шаблон | — |
| [PageHeader.vue](../../resources/js/components/layouts/PageHeader.vue) | `components/layouts` | Макет | JavaScript или шаблон | — |
| [PublicLayout.vue](../../resources/js/components/layouts/PublicLayout.vue) | `components/layouts` | Макет | JavaScript или шаблон | — |
| [SettingsSection.vue](../../resources/js/components/layouts/SettingsSection.vue) | `components/layouts` | Макет | JavaScript или шаблон | — |
| [WorkspaceLayout.vue](../../resources/js/components/layouts/WorkspaceLayout.vue) | `components/layouts` | Макет | JavaScript или шаблон | — |
| [ChatComposer.vue](../../resources/js/components/messages/ChatComposer.vue) | `components/messages` | Общий | JavaScript или шаблон | — |
| [ChatContext.vue](../../resources/js/components/messages/ChatContext.vue) | `components/messages` | Общий | JavaScript или шаблон | — |
| [ChatInbox.vue](../../resources/js/components/messages/ChatInbox.vue) | `components/messages` | Общий | JavaScript или шаблон | — |
| [ChatThreadPane.vue](../../resources/js/components/messages/ChatThreadPane.vue) | `components/messages` | Общий | JavaScript или шаблон | — |
| [CompanySelect.vue](../../resources/js/components/navigation/CompanySelect.vue) | `components/navigation` | Общий | TypeScript | — |
| [CursorControls.vue](../../resources/js/components/navigation/CursorControls.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [Footer.vue](../../resources/js/components/navigation/Footer.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [LanguageSelect.vue](../../resources/js/components/navigation/LanguageSelect.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [PublicAccountMenu.vue](../../resources/js/components/navigation/PublicAccountMenu.vue) | `components/navigation` | Общий | TypeScript | — |
| [PublicHeader.vue](../../resources/js/components/navigation/PublicHeader.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [PublicHeaderAccountData.vue](../../resources/js/components/navigation/PublicHeaderAccountData.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [PublicNavigationLinks.vue](../../resources/js/components/navigation/PublicNavigationLinks.vue) | `components/navigation` | Общий | TypeScript | — |
| [SkipLink.vue](../../resources/js/components/navigation/SkipLink.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [UiBreadcrumbs.vue](../../resources/js/components/navigation/UiBreadcrumbs.vue) | `components/navigation` | Общий | TypeScript | — |
| [UiPagination.vue](../../resources/js/components/navigation/UiPagination.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [UiTabs.vue](../../resources/js/components/navigation/UiTabs.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [WorkspaceAccountMenu.vue](../../resources/js/components/navigation/WorkspaceAccountMenu.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [WorkspaceNavigation.vue](../../resources/js/components/navigation/WorkspaceNavigation.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [WorkspaceNavigationSearch.vue](../../resources/js/components/navigation/WorkspaceNavigationSearch.vue) | `components/navigation` | Общий | JavaScript или шаблон | — |
| [NotificationBell.vue](../../resources/js/components/notifications/NotificationBell.vue) | `components/notifications` | Общий | TypeScript | — |
| [NotificationDropdown.vue](../../resources/js/components/notifications/NotificationDropdown.vue) | `components/notifications` | Общий | TypeScript | — |
| [NotificationItem.vue](../../resources/js/components/notifications/NotificationItem.vue) | `components/notifications` | Общий | TypeScript | — |
| [NotificationList.vue](../../resources/js/components/notifications/NotificationList.vue) | `components/notifications` | Общий | TypeScript | — |
| [NotificationSettings.vue](../../resources/js/components/notifications/NotificationSettings.vue) | `components/notifications` | Общий | TypeScript | — |
| [UiCommandPalette.vue](../../resources/js/components/overlays/UiCommandPalette.vue) | `components/overlays` | Общий | JavaScript или шаблон | — |
| [UiConfirmDialog.vue](../../resources/js/components/overlays/UiConfirmDialog.vue) | `components/overlays` | Общий | JavaScript или шаблон | — |
| [UiDrawer.vue](../../resources/js/components/overlays/UiDrawer.vue) | `components/overlays` | Общий | JavaScript или шаблон | — |
| [UiDropdown.vue](../../resources/js/components/overlays/UiDropdown.vue) | `components/overlays` | Общий | JavaScript или шаблон | — |
| [UiDropdownItem.vue](../../resources/js/components/overlays/UiDropdownItem.vue) | `components/overlays` | Общий | JavaScript или шаблон | — |
| [UiModal.vue](../../resources/js/components/overlays/UiModal.vue) | `components/overlays` | Общий | JavaScript или шаблон | — |
| [UiPopover.vue](../../resources/js/components/overlays/UiPopover.vue) | `components/overlays` | Общий | JavaScript или шаблон | — |
| [UiSheet.vue](../../resources/js/components/overlays/UiSheet.vue) | `components/overlays` | Общий | JavaScript или шаблон | — |
| [UiTooltip.vue](../../resources/js/components/overlays/UiTooltip.vue) | `components/overlays` | Общий | JavaScript или шаблон | — |
| [ResumeAccessHistory.vue](../../resources/js/components/resumes/ResumeAccessHistory.vue) | `components/resumes` | Общий | TypeScript | — |
| [ResumeBuilder.vue](../../resources/js/components/resumes/ResumeBuilder.vue) | `components/resumes` | Общий | TypeScript | — |
| [ResumePreview.vue](../../resources/js/components/resumes/ResumePreview.vue) | `components/resumes` | Общий | TypeScript | — |
| [UiDataTable.vue](../../resources/js/components/tables/UiDataTable.vue) | `components/tables` | Общий | JavaScript или шаблон | — |
| [UiAccordion.vue](../../resources/js/components/ui/UiAccordion.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiButton.vue](../../resources/js/components/ui/UiButton.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiCard.vue](../../resources/js/components/ui/UiCard.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiContainer.vue](../../resources/js/components/ui/UiContainer.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiDivider.vue](../../resources/js/components/ui/UiDivider.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiGrid.vue](../../resources/js/components/ui/UiGrid.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiHeading.vue](../../resources/js/components/ui/UiHeading.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiIconButton.vue](../../resources/js/components/ui/UiIconButton.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiLink.vue](../../resources/js/components/ui/UiLink.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiStack.vue](../../resources/js/components/ui/UiStack.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [UiText.vue](../../resources/js/components/ui/UiText.vue) | `components/ui` | Общий | JavaScript или шаблон | — |
| [AdminRecordDetail.vue](../../resources/js/modules/admin/components/AdminRecordDetail.vue) | `modules/admin/components` | Модульный | JavaScript или шаблон | — |
| [AvatarAssignmentsPanel.vue](../../resources/js/modules/admin/components/AvatarAssignmentsPanel.vue) | `modules/admin/components` | Модульный | JavaScript или шаблон | — |
| [AvatarCatalogPanel.vue](../../resources/js/modules/admin/components/AvatarCatalogPanel.vue) | `modules/admin/components` | Модульный | JavaScript или шаблон | — |
| [AvatarMaintenancePanel.vue](../../resources/js/modules/admin/components/AvatarMaintenancePanel.vue) | `modules/admin/components` | Модульный | JavaScript или шаблон | — |
| [FaqQuestionsEditor.vue](../../resources/js/modules/admin/components/FaqQuestionsEditor.vue) | `modules/admin/components` | Модульный | TypeScript | — |
| [OccupationLinksEditor.vue](../../resources/js/modules/admin/components/OccupationLinksEditor.vue) | `modules/admin/components` | Модульный | TypeScript | — |
| [PublicImageLibraryPanel.vue](../../resources/js/modules/admin/components/PublicImageLibraryPanel.vue) | `modules/admin/components` | Модульный | TypeScript | — |
| [AdminAvatarMediaView.vue](../../resources/js/modules/admin/pages/AdminAvatarMediaView.vue) | `modules/admin/pages` | Страница | JavaScript или шаблон | `admin.avatar-media` |
| [AdminBackupView.vue](../../resources/js/modules/admin/pages/AdminBackupView.vue) | `modules/admin/pages` | Страница | JavaScript или шаблон | `admin.backup` |
| [AdminCatalogView.vue](../../resources/js/modules/admin/pages/AdminCatalogView.vue) | `modules/admin/pages` | Страница | JavaScript или шаблон | `admin.users`, `admin.candidates`, `admin.companies`, `admin.jobs`, `admin.applications`, `admin.moderation`, `admin.verification`, `admin.audit-log` |
| [AdminContactMessagesView.vue](../../resources/js/modules/admin/pages/AdminContactMessagesView.vue) | `modules/admin/pages` | Страница | TypeScript | `admin.contact-messages` |
| [AdminContentView.vue](../../resources/js/modules/admin/pages/AdminContentView.vue) | `modules/admin/pages` | Страница | JavaScript или шаблон | `admin.content`, `admin.faq` |
| [AdminDashboardView.vue](../../resources/js/modules/admin/pages/AdminDashboardView.vue) | `modules/admin/pages` | Страница | JavaScript или шаблон | `admin.dashboard`, `admin.analytics` |
| [AdminDictionaryTranslations.vue](../../resources/js/modules/admin/pages/AdminDictionaryTranslations.vue) | `modules/admin/pages` | Страница | TypeScript | `admin.translation-dictionaries` |
| [AdminGeographyView.vue](../../resources/js/modules/admin/pages/AdminGeographyView.vue) | `modules/admin/pages` | Страница | JavaScript или шаблон | `admin.geography` |
| [AdminLanguageView.vue](../../resources/js/modules/admin/pages/AdminLanguageView.vue) | `modules/admin/pages` | Страница | JavaScript или шаблон | `admin.languages` |
| [AdminMonitoringView.vue](../../resources/js/modules/admin/pages/AdminMonitoringView.vue) | `modules/admin/pages` | Страница | JavaScript или шаблон | `admin.monitoring` |
| [AdminReferenceView.vue](../../resources/js/modules/admin/pages/AdminReferenceView.vue) | `modules/admin/pages` | Страница | JavaScript или шаблон | `admin.references` |
| [AdminTranslationTerminology.vue](../../resources/js/modules/admin/pages/AdminTranslationTerminology.vue) | `modules/admin/pages` | Страница | TypeScript | `admin.translation-terminology` |
| [AdminTranslationWorkspace.vue](../../resources/js/modules/admin/pages/AdminTranslationWorkspace.vue) | `modules/admin/pages` | Страница | TypeScript | `admin.translations` |
| [AdminSeoView.vue](../../resources/js/modules/admin/seo/AdminSeoView.vue) | `modules/admin/seo` | Модульный | JavaScript или шаблон | `admin.seo` |
| [SeoDashboardPanel.vue](../../resources/js/modules/admin/seo/SeoDashboardPanel.vue) | `modules/admin/seo` | Модульный | JavaScript или шаблон | — |
| [SeoDocumentEditor.vue](../../resources/js/modules/admin/seo/SeoDocumentEditor.vue) | `modules/admin/seo` | Модульный | JavaScript или шаблон | — |
| [SeoIndexingPanel.vue](../../resources/js/modules/admin/seo/SeoIndexingPanel.vue) | `modules/admin/seo` | Модульный | JavaScript или шаблон | — |
| [SeoSearchReports.vue](../../resources/js/modules/admin/seo/SeoSearchReports.vue) | `modules/admin/seo` | Модульный | JavaScript или шаблон | — |
| [DictionaryTranslationEditor.vue](../../resources/js/modules/admin/translation-workspace/DictionaryTranslationEditor.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [EnumTranslationTree.vue](../../resources/js/modules/admin/translation-workspace/EnumTranslationTree.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [TranslationAudit.vue](../../resources/js/modules/admin/translation-workspace/TranslationAudit.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [TranslationEditor.vue](../../resources/js/modules/admin/translation-workspace/TranslationEditor.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [TranslationExport.vue](../../resources/js/modules/admin/translation-workspace/TranslationExport.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [TranslationImport.vue](../../resources/js/modules/admin/translation-workspace/TranslationImport.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [TranslationMachine.vue](../../resources/js/modules/admin/translation-workspace/TranslationMachine.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [TranslationPreview.vue](../../resources/js/modules/admin/translation-workspace/TranslationPreview.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [TranslationProviderSettings.vue](../../resources/js/modules/admin/translation-workspace/TranslationProviderSettings.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [TranslationSuggestions.vue](../../resources/js/modules/admin/translation-workspace/TranslationSuggestions.vue) | `modules/admin/translation-workspace` | Модульный | TypeScript | — |
| [EmployerAnalyticsView.vue](../../resources/js/modules/analytics/pages/EmployerAnalyticsView.vue) | `modules/analytics/pages` | Страница | JavaScript или шаблон | `employer.analytics` |
| [ApplicationReviewEvidence.vue](../../resources/js/modules/applications/components/ApplicationReviewEvidence.vue) | `modules/applications/components` | Модульный | TypeScript | — |
| [ApplicationReviewHistory.vue](../../resources/js/modules/applications/components/ApplicationReviewHistory.vue) | `modules/applications/components` | Модульный | TypeScript | — |
| [ApplicationStageBadge.vue](../../resources/js/modules/applications/components/ApplicationStageBadge.vue) | `modules/applications/components` | Модульный | TypeScript | — |
| [ApplicationView.vue](../../resources/js/modules/applications/pages/ApplicationView.vue) | `modules/applications/pages` | Страница | JavaScript или шаблон | `employer.applications.show` |
| [CandidateApplicationsView.vue](../../resources/js/modules/applications/pages/CandidateApplicationsView.vue) | `modules/applications/pages` | Страница | JavaScript или шаблон | `candidate.applications` |
| [EmployerApplicationsView.vue](../../resources/js/modules/applications/pages/EmployerApplicationsView.vue) | `modules/applications/pages` | Страница | JavaScript или шаблон | `employer.candidates` |
| [AvatarMediaResults.vue](../../resources/js/modules/avatars/components/AvatarMediaResults.vue) | `modules/avatars/components` | Модульный | JavaScript или шаблон | — |
| [AvatarPicker.vue](../../resources/js/modules/avatars/components/AvatarPicker.vue) | `modules/avatars/components` | Модульный | JavaScript или шаблон | — |
| [CandidatePreferencesEditor.vue](../../resources/js/modules/candidate-preferences/components/CandidatePreferencesEditor.vue) | `modules/candidate-preferences/components` | Модульный | JavaScript или шаблон | — |
| [PreferencesView.vue](../../resources/js/modules/candidate-preferences/pages/PreferencesView.vue) | `modules/candidate-preferences/pages` | Страница | JavaScript или шаблон | `candidate.preferences` |
| [CandidateInvitationForm.vue](../../resources/js/modules/candidate-profile/components/CandidateInvitationForm.vue) | `modules/candidate-profile/components` | Модульный | TypeScript | — |
| [CandidateProfile.vue](../../resources/js/modules/candidate-profile/components/CandidateProfile.vue) | `modules/candidate-profile/components` | Модульный | JavaScript или шаблон | — |
| [CandidateProfileHeader.vue](../../resources/js/modules/candidate-profile/components/CandidateProfileHeader.vue) | `modules/candidate-profile/components` | Модульный | TypeScript | — |
| [CandidateExperienceForm.vue](../../resources/js/modules/candidate-profile/components/editors/CandidateExperienceForm.vue) | `modules/candidate-profile/components/editors` | Модульный | TypeScript | — |
| [CandidateIdentityForm.vue](../../resources/js/modules/candidate-profile/components/editors/CandidateIdentityForm.vue) | `modules/candidate-profile/components/editors` | Модульный | JavaScript или шаблон | — |
| [CertificationForm.vue](../../resources/js/modules/candidate-profile/components/editors/CertificationForm.vue) | `modules/candidate-profile/components/editors` | Модульный | TypeScript | — |
| [EducationForm.vue](../../resources/js/modules/candidate-profile/components/editors/EducationForm.vue) | `modules/candidate-profile/components/editors` | Модульный | TypeScript | — |
| [EntrySection.vue](../../resources/js/modules/candidate-profile/components/editors/EntrySection.vue) | `modules/candidate-profile/components/editors` | Модульный | JavaScript или шаблон | — |
| [LanguageEditor.vue](../../resources/js/modules/candidate-profile/components/editors/LanguageEditor.vue) | `modules/candidate-profile/components/editors` | Модульный | TypeScript | — |
| [PortfolioEditor.vue](../../resources/js/modules/candidate-profile/components/editors/PortfolioEditor.vue) | `modules/candidate-profile/components/editors` | Модульный | JavaScript или шаблон | — |
| [ProfileEntryCard.vue](../../resources/js/modules/candidate-profile/components/editors/ProfileEntryCard.vue) | `modules/candidate-profile/components/editors` | Модульный | JavaScript или шаблон | — |
| [SkillsEditor.vue](../../resources/js/modules/candidate-profile/components/editors/SkillsEditor.vue) | `modules/candidate-profile/components/editors` | Модульный | TypeScript | — |
| [CandidateDetail.vue](../../resources/js/modules/candidate-profile/pages/CandidateDetail.vue) | `modules/candidate-profile/pages` | Страница | JavaScript или шаблон | `candidate-public`, `employer.candidate-detail` |
| [ProfileView.vue](../../resources/js/modules/candidate-profile/pages/ProfileView.vue) | `modules/candidate-profile/pages` | Страница | JavaScript или шаблон | `candidate.profile` |
| [CandidateDashboard.vue](../../resources/js/modules/candidate/pages/CandidateDashboard.vue) | `modules/candidate/pages` | Страница | JavaScript или шаблон | `candidate.dashboard` |
| [CandidateStatisticsView.vue](../../resources/js/modules/candidate/pages/CandidateStatisticsView.vue) | `modules/candidate/pages` | Страница | JavaScript или шаблон | `candidate.statistics` |
| [CompanyBrandHeader.vue](../../resources/js/modules/companies/components/CompanyBrandHeader.vue) | `modules/companies/components` | Модульный | TypeScript | — |
| [CompanyDirectoryCard.vue](../../resources/js/modules/companies/components/CompanyDirectoryCard.vue) | `modules/companies/components` | Модульный | TypeScript | — |
| [CompanyDirectoryFilters.vue](../../resources/js/modules/companies/components/CompanyDirectoryFilters.vue) | `modules/companies/components` | Модульный | TypeScript | — |
| [TeamActivityPanels.vue](../../resources/js/modules/companies/components/TeamActivityPanels.vue) | `modules/companies/components` | Модульный | JavaScript или шаблон | — |
| [CompanyForm.vue](../../resources/js/modules/companies/pages/CompanyForm.vue) | `modules/companies/pages` | Страница | JavaScript или шаблон | `employer.company` |
| [CompanyIndexView.vue](../../resources/js/modules/companies/pages/CompanyIndexView.vue) | `modules/companies/pages` | Страница | TypeScript | `companies` |
| [CompanyInvitationView.vue](../../resources/js/modules/companies/pages/CompanyInvitationView.vue) | `modules/companies/pages` | Страница | JavaScript или шаблон | `company-invitation` |
| [CompanyShow.vue](../../resources/js/modules/companies/pages/CompanyShow.vue) | `modules/companies/pages` | Страница | JavaScript или шаблон | `company-details` |
| [TeamView.vue](../../resources/js/modules/companies/pages/TeamView.vue) | `modules/companies/pages` | Страница | JavaScript или шаблон | `employer.team` |
| [EmployerDashboard.vue](../../resources/js/modules/employer/pages/EmployerDashboard.vue) | `modules/employer/pages` | Страница | JavaScript или шаблон | `employer.dashboard` |
| [GeographyBranch.vue](../../resources/js/modules/geography/components/GeographyBranch.vue) | `modules/geography/components` | Модульный | JavaScript или шаблон | — |
| [GeographyEditor.vue](../../resources/js/modules/geography/components/GeographyEditor.vue) | `modules/geography/components` | Модульный | JavaScript или шаблон | — |
| [AuthPanel.vue](../../resources/js/modules/identity/components/AuthPanel.vue) | `modules/identity/components` | Модульный | TypeScript | — |
| [DemoSignInPanel.vue](../../resources/js/modules/identity/components/DemoSignInPanel.vue) | `modules/identity/components` | Модульный | TypeScript | — |
| [PasswordSetupFields.vue](../../resources/js/modules/identity/components/PasswordSetupFields.vue) | `modules/identity/components` | Модульный | TypeScript | — |
| [RegistrationDetails.vue](../../resources/js/modules/identity/components/RegistrationDetails.vue) | `modules/identity/components` | Модульный | TypeScript | — |
| [RegistrationOverview.vue](../../resources/js/modules/identity/components/RegistrationOverview.vue) | `modules/identity/components` | Модульный | TypeScript | — |
| [AccountSecurityView.vue](../../resources/js/modules/identity/pages/AccountSecurityView.vue) | `modules/identity/pages` | Страница | JavaScript или шаблон | `account-security` |
| [ForgotPasswordView.vue](../../resources/js/modules/identity/pages/ForgotPasswordView.vue) | `modules/identity/pages` | Страница | JavaScript или шаблон | `forgot-password` |
| [LoginView.vue](../../resources/js/modules/identity/pages/LoginView.vue) | `modules/identity/pages` | Страница | JavaScript или шаблон | `login` |
| [RegisterView.vue](../../resources/js/modules/identity/pages/RegisterView.vue) | `modules/identity/pages` | Страница | JavaScript или шаблон | `register`, `register-candidate`, `register-employer` |
| [ResetPasswordView.vue](../../resources/js/modules/identity/pages/ResetPasswordView.vue) | `modules/identity/pages` | Страница | JavaScript или шаблон | `reset-password` |
| [SessionsView.vue](../../resources/js/modules/identity/pages/SessionsView.vue) | `modules/identity/pages` | Страница | JavaScript или шаблон | `account-sessions` |
| [VerifyEmailView.vue](../../resources/js/modules/identity/pages/VerifyEmailView.vue) | `modules/identity/pages` | Страница | JavaScript или шаблон | `verify-email`, `email-verified` |
| [InterviewForm.vue](../../resources/js/modules/interviews/components/InterviewForm.vue) | `modules/interviews/components` | Модульный | TypeScript | — |
| [InterviewHistory.vue](../../resources/js/modules/interviews/components/InterviewHistory.vue) | `modules/interviews/components` | Модульный | TypeScript | — |
| [CalendarView.vue](../../resources/js/modules/interviews/pages/CalendarView.vue) | `modules/interviews/pages` | Страница | JavaScript или шаблон | `employer.calendar`, `employer.interviews` |
| [InterviewsView.vue](../../resources/js/modules/interviews/pages/InterviewsView.vue) | `modules/interviews/pages` | Страница | JavaScript или шаблон | `candidate.interviews` |
| [JobDetailActions.vue](../../resources/js/modules/jobs/components/JobDetailActions.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobDiscoveryBranches.vue](../../resources/js/modules/jobs/components/JobDiscoveryBranches.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobDraftsTable.vue](../../resources/js/modules/jobs/components/JobDraftsTable.vue) | `modules/jobs/components` | Модульный | JavaScript или шаблон | — |
| [JobFilterChips.vue](../../resources/js/modules/jobs/components/JobFilterChips.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobFilterDrawer.vue](../../resources/js/modules/jobs/components/JobFilterDrawer.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobFilterLookup.vue](../../resources/js/modules/jobs/components/JobFilterLookup.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobFilters.vue](../../resources/js/modules/jobs/components/JobFilters.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobManagementDialog.vue](../../resources/js/modules/jobs/components/JobManagementDialog.vue) | `modules/jobs/components` | Модульный | JavaScript или шаблон | — |
| [JobManagementMetrics.vue](../../resources/js/modules/jobs/components/JobManagementMetrics.vue) | `modules/jobs/components` | Модульный | JavaScript или шаблон | — |
| [JobQuickPreview.vue](../../resources/js/modules/jobs/components/JobQuickPreview.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobResultsHeader.vue](../../resources/js/modules/jobs/components/JobResultsHeader.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobSearchBar.vue](../../resources/js/modules/jobs/components/JobSearchBar.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobShareDialog.vue](../../resources/js/modules/jobs/components/JobShareDialog.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobSortSelect.vue](../../resources/js/modules/jobs/components/JobSortSelect.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [SavedSearchDialog.vue](../../resources/js/modules/jobs/components/SavedSearchDialog.vue) | `modules/jobs/components` | Модульный | TypeScript | — |
| [JobAdditionalLocations.vue](../../resources/js/modules/jobs/components/editor/JobAdditionalLocations.vue) | `modules/jobs/components/editor` | Модульный | TypeScript | — |
| [JobApplication.vue](../../resources/js/modules/jobs/components/editor/JobApplication.vue) | `modules/jobs/components/editor` | Модульный | JavaScript или шаблон | — |
| [JobBasics.vue](../../resources/js/modules/jobs/components/editor/JobBasics.vue) | `modules/jobs/components/editor` | Модульный | JavaScript или шаблон | — |
| [JobCategorySelector.vue](../../resources/js/modules/jobs/components/editor/JobCategorySelector.vue) | `modules/jobs/components/editor` | Модульный | JavaScript или шаблон | — |
| [JobCertificationSelect.vue](../../resources/js/modules/jobs/components/editor/JobCertificationSelect.vue) | `modules/jobs/components/editor` | Модульный | TypeScript | — |
| [JobCompanyField.vue](../../resources/js/modules/jobs/components/editor/JobCompanyField.vue) | `modules/jobs/components/editor` | Модульный | TypeScript | — |
| [JobCompensation.vue](../../resources/js/modules/jobs/components/editor/JobCompensation.vue) | `modules/jobs/components/editor` | Модульный | JavaScript или шаблон | — |
| [JobConditions.vue](../../resources/js/modules/jobs/components/editor/JobConditions.vue) | `modules/jobs/components/editor` | Модульный | JavaScript или шаблон | — |
| [JobDescription.vue](../../resources/js/modules/jobs/components/editor/JobDescription.vue) | `modules/jobs/components/editor` | Модульный | TypeScript | — |
| [JobForm.vue](../../resources/js/modules/jobs/components/editor/JobForm.vue) | `modules/jobs/components/editor` | Модульный | JavaScript или шаблон | — |
| [JobPreview.vue](../../resources/js/modules/jobs/components/editor/JobPreview.vue) | `modules/jobs/components/editor` | Модульный | JavaScript или шаблон | — |
| [JobQualifications.vue](../../resources/js/modules/jobs/components/editor/JobQualifications.vue) | `modules/jobs/components/editor` | Модульный | JavaScript или шаблон | — |
| [DiscoveryView.vue](../../resources/js/modules/jobs/pages/DiscoveryView.vue) | `modules/jobs/pages` | Страница | TypeScript | `candidate.recommendations`, `candidate.favorites`, `candidate.saved-matches` |
| [JobDetailView.vue](../../resources/js/modules/jobs/pages/JobDetailView.vue) | `modules/jobs/pages` | Страница | JavaScript или шаблон | `employer.jobs.show` |
| [JobDiscoveryView.vue](../../resources/js/modules/jobs/pages/JobDiscoveryView.vue) | `modules/jobs/pages` | Страница | TypeScript | `job-categories`, `job-categories-detail`, `job-locations`, `job-locations-detail` |
| [JobDraftsView.vue](../../resources/js/modules/jobs/pages/JobDraftsView.vue) | `modules/jobs/pages` | Страница | JavaScript или шаблон | `employer.jobs.drafts` |
| [JobFormView.vue](../../resources/js/modules/jobs/pages/JobFormView.vue) | `modules/jobs/pages` | Страница | JavaScript или шаблон | `employer.jobs.new`, `employer.jobs.edit` |
| [JobIndex.vue](../../resources/js/modules/jobs/pages/JobIndex.vue) | `modules/jobs/pages` | Страница | TypeScript | `jobs`, `candidate.jobs` |
| [JobShow.vue](../../resources/js/modules/jobs/pages/JobShow.vue) | `modules/jobs/pages` | Страница | JavaScript или шаблон | `job-details` |
| [JobsView.vue](../../resources/js/modules/jobs/pages/JobsView.vue) | `modules/jobs/pages` | Страница | JavaScript или шаблон | `employer.jobs` |
| [SavedSearchesView.vue](../../resources/js/modules/jobs/pages/SavedSearchesView.vue) | `modules/jobs/pages` | Страница | JavaScript или шаблон | `candidate.saved-searches` |
| [ChatView.vue](../../resources/js/modules/messaging/pages/ChatView.vue) | `modules/messaging/pages` | Страница | JavaScript или шаблон | `candidate.messages`, `employer.messages` |
| [CandidateNotificationsView.vue](../../resources/js/modules/notifications/pages/CandidateNotificationsView.vue) | `modules/notifications/pages` | Страница | TypeScript | `candidate.notifications` |
| [EmployerActivityView.vue](../../resources/js/modules/notifications/pages/EmployerActivityView.vue) | `modules/notifications/pages` | Страница | TypeScript | `employer.notifications` |
| [NotificationCenter.vue](../../resources/js/modules/notifications/pages/NotificationCenter.vue) | `modules/notifications/pages` | Страница | TypeScript | — |
| [CandidateOffersView.vue](../../resources/js/modules/offers/pages/CandidateOffersView.vue) | `modules/offers/pages` | Страница | JavaScript или шаблон | `candidate.offers` |
| [EmployerOffersView.vue](../../resources/js/modules/offers/pages/EmployerOffersView.vue) | `modules/offers/pages` | Страница | JavaScript или шаблон | `employer.offers` |
| [OnboardingReturn.vue](../../resources/js/modules/onboarding/components/OnboardingReturn.vue) | `modules/onboarding/components` | Модульный | TypeScript | — |
| [OnboardingView.vue](../../resources/js/modules/onboarding/pages/OnboardingView.vue) | `modules/onboarding/pages` | Страница | TypeScript | `candidate.onboarding`, `employer.onboarding` |
| [ContactHelp.vue](../../resources/js/modules/public/components/ContactHelp.vue) | `modules/public/components` | Модульный | TypeScript | — |
| [HomeJobSearch.vue](../../resources/js/modules/public/components/HomeJobSearch.vue) | `modules/public/components` | Модульный | TypeScript | — |
| [AboutView.vue](../../resources/js/modules/public/pages/AboutView.vue) | `modules/public/pages` | Страница | JavaScript или шаблон | `about` |
| [AccessibilityStatementView.vue](../../resources/js/modules/public/pages/AccessibilityStatementView.vue) | `modules/public/pages` | Страница | JavaScript или шаблон | `accessibility` |
| [ChangelogView.vue](../../resources/js/modules/public/pages/ChangelogView.vue) | `modules/public/pages` | Страница | TypeScript | `changelog` |
| [ContactView.vue](../../resources/js/modules/public/pages/ContactView.vue) | `modules/public/pages` | Страница | TypeScript | `contact`, `report-content` |
| [CookieSettingsView.vue](../../resources/js/modules/public/pages/CookieSettingsView.vue) | `modules/public/pages` | Страница | JavaScript или шаблон | `cookies` |
| [FaqView.vue](../../resources/js/modules/public/pages/FaqView.vue) | `modules/public/pages` | Страница | TypeScript | `faq` |
| [HelpCenterView.vue](../../resources/js/modules/public/pages/HelpCenterView.vue) | `modules/public/pages` | Страница | JavaScript или шаблон | `help` |
| [HomeView.vue](../../resources/js/modules/public/pages/HomeView.vue) | `modules/public/pages` | Страница | TypeScript | `home` |
| [LegalDocumentView.vue](../../resources/js/modules/public/pages/LegalDocumentView.vue) | `modules/public/pages` | Страница | TypeScript | `privacy`, `terms` |
| [NotFoundView.vue](../../resources/js/modules/public/pages/NotFoundView.vue) | `modules/public/pages` | Страница | JavaScript или шаблон | `not-found` |
| [CandidateBooleanSearch.vue](../../resources/js/modules/recruitment/components/CandidateBooleanSearch.vue) | `modules/recruitment/components` | Модульный | TypeScript | — |
| [CandidateQuickPreview.vue](../../resources/js/modules/recruitment/components/CandidateQuickPreview.vue) | `modules/recruitment/components` | Модульный | TypeScript | — |
| [CandidateSearchFilters.vue](../../resources/js/modules/recruitment/components/CandidateSearchFilters.vue) | `modules/recruitment/components` | Модульный | JavaScript или шаблон | — |
| [CandidateSearchSelection.vue](../../resources/js/modules/recruitment/components/CandidateSearchSelection.vue) | `modules/recruitment/components` | Модульный | JavaScript или шаблон | — |
| [PipelineResults.vue](../../resources/js/modules/recruitment/components/PipelineResults.vue) | `modules/recruitment/components` | Модульный | TypeScript | — |
| [PipelineStageSelect.vue](../../resources/js/modules/recruitment/components/PipelineStageSelect.vue) | `modules/recruitment/components` | Модульный | TypeScript | — |
| [ScorecardPanel.vue](../../resources/js/modules/recruitment/components/ScorecardPanel.vue) | `modules/recruitment/components` | Модульный | JavaScript или шаблон | — |
| [CandidateListsView.vue](../../resources/js/modules/recruitment/pages/CandidateListsView.vue) | `modules/recruitment/pages` | Страница | JavaScript или шаблон | `employer.candidate-lists` |
| [CandidateMatch.vue](../../resources/js/modules/recruitment/pages/CandidateMatch.vue) | `modules/recruitment/pages` | Страница | JavaScript или шаблон | `employer.jobs.matches` |
| [CandidateSearch.vue](../../resources/js/modules/recruitment/pages/CandidateSearch.vue) | `modules/recruitment/pages` | Страница | JavaScript или шаблон | `employer.candidate-search` |
| [FavoriteCandidatesView.vue](../../resources/js/modules/recruitment/pages/FavoriteCandidatesView.vue) | `modules/recruitment/pages` | Страница | JavaScript или шаблон | `employer.favorite-candidates` |
| [PipelineView.vue](../../resources/js/modules/recruitment/pages/PipelineView.vue) | `modules/recruitment/pages` | Страница | JavaScript или шаблон | `employer.pipeline` |
| [RecommendedCandidatesView.vue](../../resources/js/modules/recruitment/pages/RecommendedCandidatesView.vue) | `modules/recruitment/pages` | Страница | JavaScript или шаблон | `employer.recommended-candidates` |
| [SavedCandidateSearchesView.vue](../../resources/js/modules/recruitment/pages/SavedCandidateSearchesView.vue) | `modules/recruitment/pages` | Страница | JavaScript или шаблон | `employer.saved-searches` |
| [ScorecardCompareView.vue](../../resources/js/modules/recruitment/pages/ScorecardCompareView.vue) | `modules/recruitment/pages` | Страница | JavaScript или шаблон | `employer.candidates.compare` |
| [TasksView.vue](../../resources/js/modules/recruitment/pages/TasksView.vue) | `modules/recruitment/pages` | Страница | JavaScript или шаблон | `employer.tasks` |
| [ReportsView.vue](../../resources/js/modules/reports/pages/ReportsView.vue) | `modules/reports/pages` | Страница | JavaScript или шаблон | `employer.reports` |
| [ResumeCard.vue](../../resources/js/modules/resumes/components/ResumeCard.vue) | `modules/resumes/components` | Модульный | TypeScript | — |
| [ResumeManager.vue](../../resources/js/modules/resumes/components/ResumeManager.vue) | `modules/resumes/components` | Модульный | JavaScript или шаблон | — |
| [ResumeUploadDialog.vue](../../resources/js/modules/resumes/components/ResumeUploadDialog.vue) | `modules/resumes/components` | Модульный | TypeScript | — |
| [ResumeAlerts.vue](../../resources/js/modules/resumes/pages/ResumeAlerts.vue) | `modules/resumes/pages` | Страница | JavaScript или шаблон | `employer.alerts` |
| [ResumesView.vue](../../resources/js/modules/resumes/pages/ResumesView.vue) | `modules/resumes/pages` | Страница | JavaScript или шаблон | `candidate.resumes` |
| [CandidatePrivacyEditor.vue](../../resources/js/modules/settings/components/CandidatePrivacyEditor.vue) | `modules/settings/components` | Модульный | JavaScript или шаблон | — |
| [FieldActionsEditor.vue](../../resources/js/modules/settings/components/FieldActionsEditor.vue) | `modules/settings/components` | Модульный | JavaScript или шаблон | — |
| [PublicHeaderOrderEditor.vue](../../resources/js/modules/settings/components/PublicHeaderOrderEditor.vue) | `modules/settings/components` | Модульный | JavaScript или шаблон | — |
| [SystemDatasetStatusPanel.vue](../../resources/js/modules/settings/components/SystemDatasetStatusPanel.vue) | `modules/settings/components` | Модульный | TypeScript | — |
| [AdminJobDetailSectionsView.vue](../../resources/js/modules/settings/pages/AdminJobDetailSectionsView.vue) | `modules/settings/pages` | Страница | TypeScript | `admin.page-sections` |
| [AdminPlatformQualityView.vue](../../resources/js/modules/settings/pages/AdminPlatformQualityView.vue) | `modules/settings/pages` | Страница | TypeScript | `admin.platform-quality` |
| [AdminSettingsView.vue](../../resources/js/modules/settings/pages/AdminSettingsView.vue) | `modules/settings/pages` | Страница | JavaScript или шаблон | `admin.settings` |
| [AdminThemeView.vue](../../resources/js/modules/settings/pages/AdminThemeView.vue) | `modules/settings/pages` | Страница | TypeScript | `admin.themes` |
| [CandidatePrivacyView.vue](../../resources/js/modules/settings/pages/CandidatePrivacyView.vue) | `modules/settings/pages` | Страница | JavaScript или шаблон | `candidate.privacy` |
| [CandidateSettingsView.vue](../../resources/js/modules/settings/pages/CandidateSettingsView.vue) | `modules/settings/pages` | Страница | JavaScript или шаблон | `candidate.settings` |
| [EmployerSettingsView.vue](../../resources/js/modules/settings/pages/EmployerSettingsView.vue) | `modules/settings/pages` | Страница | JavaScript или шаблон | `employer.settings` |
| [ThemePlayground.vue](../../resources/js/modules/settings/theme/ThemePlayground.vue) | `modules/settings/theme` | Модульный | TypeScript | — |
| [ThemePreview.vue](../../resources/js/modules/settings/theme/ThemePreview.vue) | `modules/settings/theme` | Модульный | TypeScript | — |
| [TalentPoolView.vue](../../resources/js/modules/talent-pool/pages/TalentPoolView.vue) | `modules/talent-pool/pages` | Страница | JavaScript или шаблон | `employer.talent-pool` |

[Контракты компонентов](../design-system/components.md) · [Формы](../design-system/forms.md) · [Токены](../design-system/tokens.md) · [Проверки](TEST_RESULTS.md)
