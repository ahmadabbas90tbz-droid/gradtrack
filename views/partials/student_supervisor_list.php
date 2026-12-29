<?php
/**
 * Shared Left Conversation List Panel for Student Contact Supervisor (WhatsApp Web-style).
 * Expected variables:
 * - $supervisorList (array from ChatService::getStudentSupervisorDirectory)
 * - $activeSupervisorKey (string)
 * - $baseUrl (string)
 */
$supervisorList = $supervisorList ?? [];
$activeSupervisorKey = $activeSupervisorKey ?? ($supervisorList[0]['key'] ?? '');
$totalSups = count($supervisorList);
?>
<aside class="gt-sup-wa-sidebar" aria-label="Supervisor Conversations">
    <div class="gt-sup-wa-sidebar-head">
        <div class="d-flex align-items-center gap-2 min-w-0">
            <a href="<?php echo htmlspecialchars($baseUrl . '/student/messages', ENT_QUOTES, 'UTF-8'); ?>"
               class="btn btn-sm btn-light border rounded-circle d-inline-flex align-items-center justify-content-center text-dark flex-shrink-0"
               style="width: 34px; height: 34px;"
               title="Back to Communication"
               aria-label="Back to Communication">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
            </a>
            <div class="min-w-0">
                <div class="gt-sup-wa-sidebar-title text-truncate">
                    <span class="d-none d-lg-inline">Supervisor Conversations</span>
                    <span class="d-lg-none">Contact Supervisors</span>
                </div>
                <div class="gt-sup-wa-sidebar-sub text-truncate">
                    <?php echo $totalSups; ?> assigned supervisor<?php echo $totalSups === 1 ? '' : 's'; ?>
                </div>
            </div>
        </div>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1 flex-shrink-0">
            <?php echo $totalSups; ?>
        </span>
    </div>

    <div class="gt-sup-wa-list" role="listbox" aria-label="Authorized Supervisors">
        <?php if (empty($supervisorList)): ?>
            <div class="gt-sup-wa-empty text-center p-4">
                <div class="gt-sup-wa-empty-icon mx-auto mb-2">
                    <i class="bi bi-person-x" aria-hidden="true"></i>
                </div>
                <div class="fw-semibold text-dark small">No Supervisor Assigned</div>
                <div class="text-muted mt-1" style="font-size: 0.78rem;">Your assigned Primary Supervisor will appear here once configured.</div>
            </div>
        <?php else: ?>
            <?php foreach ($supervisorList as $item): ?>
                <?php
                $sKey = (string)$item['key'];
                $sName = (string)$item['name'];
                $sInitial = strtoupper(substr($sName ?: 'S', 0, 1));
                $isPrimary = !empty($item['is_primary']);
                $canMsg = !empty($item['can_message']);
                $isActive = ($sKey === $activeSupervisorKey);
                $unread = (int)($item['unread_count'] ?? 0);
                $timeStr = (string)($item['last_message_time'] ?? '');
                $previewStr = (string)($item['last_message'] ?? '');
                $roleClass = $isPrimary ? 'gt-sup-role-primary' : 'gt-sup-role-cosup';
                ?>
                <button type="button"
                        class="gt-sup-wa-item <?php echo $isActive ? 'active' : ''; ?> <?php echo $canMsg ? '' : 'gt-sup-wa-item--restricted'; ?>"
                        role="option"
                        aria-selected="<?php echo $isActive ? 'true' : 'false'; ?>"
                        data-sup-key="<?php echo htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8'); ?>"
                        data-sup-conv-id="<?php echo (int)($item['conversation_id'] ?? 0); ?>"
                        data-sup-id="<?php echo (int)$item['supervisor_id']; ?>"
                        data-sup-name="<?php echo htmlspecialchars($sName, ENT_QUOTES, 'UTF-8'); ?>"
                        data-sup-email="<?php echo htmlspecialchars((string)($item['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                        data-sup-dept="<?php echo htmlspecialchars((string)($item['department_name'] ?? 'Faculty'), ENT_QUOTES, 'UTF-8'); ?>"
                        data-sup-class="<?php echo htmlspecialchars((string)($item['class_label'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                        data-sup-group="<?php echo htmlspecialchars((string)($item['group_code'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                        data-sup-role="<?php echo htmlspecialchars((string)$item['role_label'], ENT_QUOTES, 'UTF-8'); ?>"
                        data-sup-primary="<?php echo $isPrimary ? '1' : '0'; ?>"
                        data-sup-can-msg="<?php echo $canMsg ? '1' : '0'; ?>"
                        data-sup-reason="<?php echo htmlspecialchars((string)($item['restriction_reason'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="gt-sup-wa-avatar <?php echo $isPrimary ? 'gt-sup-wa-avatar--primary' : 'gt-sup-wa-avatar--cosup'; ?>" aria-hidden="true">
                        <?php echo htmlspecialchars($sInitial, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <span class="gt-sup-wa-item-body min-w-0 flex-grow-1">
                        <span class="gt-sup-wa-item-top">
                            <span class="gt-sup-wa-item-name text-truncate"><?php echo htmlspecialchars($sName, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="gt-sup-wa-item-time" data-sup-time="<?php echo htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($timeStr, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </span>
                        <span class="gt-sup-wa-item-badges">
                            <span class="gt-sup-role-badge <?php echo $roleClass; ?>">
                                <?php echo htmlspecialchars((string)$item['role_label'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <?php if (!empty($item['group_code'])): ?>
                                <span class="gt-sup-ctx-code"><?php echo htmlspecialchars((string)$item['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                            <?php if (!$canMsg): ?>
                                <span class="gt-sup-restricted-pill" title="Direct private chat is restricted to Primary Supervisor">
                                    <i class="bi bi-lock-fill" aria-hidden="true"></i> Read-only
                                </span>
                            <?php endif; ?>
                        </span>
                        <span class="gt-sup-wa-item-bottom">
                            <span class="gt-sup-wa-item-preview text-truncate" data-sup-preview="<?php echo htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($previewStr, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <?php if ($unread > 0): ?>
                                <span class="badge bg-primary rounded-pill gt-sup-wa-unread" data-sup-unread="<?php echo htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo $unread > 99 ? '99+' : $unread; ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-primary rounded-pill gt-sup-wa-unread d-none" data-sup-unread="<?php echo htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8'); ?>">0</span>
                            <?php endif; ?>
                        </span>
                    </span>
                </button>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</aside>
