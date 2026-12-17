/**
 * ZHS Site Audit and SEO Diagnostics - Interactive Dashboard Controller
 *
 * Handles AJAX/REST live audits, filtering, search, animations,
 * accordion mechanics, print export, and JSON downloads.
 *
 * @package    ZHS_Site_Audit_SEO_Diagnostics
 * @subpackage ZHS_Site_Audit_SEO_Diagnostics/assets/js
 * @author     MD. Ziaul Hasan <https://mdziaulhasan.com/>
 * @license    GPL-2.0+
 */

(function () {
	'use strict';

	// Validate configuration injected via wp_localize_script
	if (typeof window.zhsAuditConfig === 'undefined' && typeof window.seoInspectorConfig === 'undefined') {
		console.warn('SEO Inspector: Config object not detected.');
		return;
	}

	const config = window.zhsAuditConfig || window.seoInspectorConfig;

	// Component State
	const state = {
		auditData: config.initialData || null,
		activeCategory: 'all',
		activeStatus: 'all',
		searchQuery: '',
		isAllExpanded: false,
		isAuditing: false,
		auditMode: config.auditMode || 'single',
		selectedUrls: config.scannedUrls && config.scannedUrls.length ? config.scannedUrls : [ config.targetUrl || config.siteUrl ],
		isDropdownOpen: false,
	};

	// DOM Elements Cache
	let elements = {};

	/**
	 * Initialize Dashboard once DOM is ready.
	 */
	function init() {
		cacheElements();
		bindEvents();

		// Synchronize checkboxes and dropdown display with persistent scope
		if (elements.msMasterCheckbox && state.auditMode === 'full_site') {
			elements.msMasterCheckbox.checked = true;
			if (elements.msPageCheckboxes) {
				elements.msPageCheckboxes.forEach(function (cb) { cb.checked = true; });
			}
		} else if (elements.msPageCheckboxes && state.selectedUrls && state.selectedUrls.length > 0) {
			elements.msPageCheckboxes.forEach(function (cb) {
				cb.checked = state.selectedUrls.indexOf(cb.value) !== -1;
			});
			if (elements.msMasterCheckbox) {
				elements.msMasterCheckbox.checked = (state.selectedUrls.length === elements.msPageCheckboxes.length);
			}
		}
		updateMultiSelectUI();

		if (state.auditData && Array.isArray(state.auditData.checks) && state.auditData.checks.length > 0) {
			renderDashboard(state.auditData, false);
		} else {
			triggerLiveAudit();
		}
	}

	/**
	 * Cache required DOM nodes.
	 */
	function cacheElements() {
		elements = {
			app: document.getElementById('seo-inspector-app'),
			btnRecheck: document.getElementById('si-btn-recheck'),
			btnExport: document.getElementById('si-btn-export'),
			btnJson: document.getElementById('si-btn-json'),
			btnToggleAll: document.getElementById('si-toggle-all-btn'),
			toggleAllText: document.getElementById('si-toggle-all-text'),
			banner: document.getElementById('si-notification-banner'),
			bannerMsg: document.getElementById('si-notification-msg'),
			lastAuditTime: document.getElementById('si-last-audit-time'),
			currentPageName: document.getElementById('si-current-page-name'),
			currentPageUrl: document.getElementById('si-current-page-url'),

			// Multi-Select Elements
			msWrap: document.getElementById('si-multiselect-wrap'),
			msTrigger: document.getElementById('si-multiselect-trigger'),
			msLabel: document.getElementById('si-multiselect-label'),
			msBadge: document.getElementById('si-multiselect-badge'),
			msPanel: document.getElementById('si-multiselect-panel'),
			msSearchInput: document.getElementById('si-ms-search-input'),
			msSelectAllBtn: document.getElementById('si-ms-select-all'),
			msClearAllBtn: document.getElementById('si-ms-clear-all'),
			msMasterCheckbox: document.getElementById('si-cb-full-site'),
			msPageCheckboxes: document.querySelectorAll('.si-ms-checkbox.page-checkbox'),
			msSelectedSummary: document.getElementById('si-ms-selected-summary'),
			btnRunMsAudit: document.getElementById('si-btn-run-ms-audit'),

			// KPIs
			scoreDialProgress: document.getElementById('si-dial-progress'),
			scoreValue: document.getElementById('si-score-value'),
			gradeBadge: document.getElementById('si-grade-badge'),
			gradeDesc: document.getElementById('si-grade-desc'),
			passedCount: document.getElementById('si-passed-count'),
			partialCount: document.getElementById('si-partial-count'),
			failedCount: document.getElementById('si-failed-count'),

			// Categories
			categoryBarsList: document.getElementById('si-category-bars'),

			// Filter Controls
			categoryTabs: document.querySelectorAll('#si-category-tabs .si-tab-btn'),
			statusPills: document.querySelectorAll('#si-status-pills .si-pill-btn'),
			searchInput: document.getElementById('si-search-input'),
			statCards: document.querySelectorAll('.si-kpi-stat-card'),

			// Checks
			checksList: document.getElementById('si-checks-list'),

			// Tools, Quick Fix Modals & Review Nudge
			btnLlmsModal: document.getElementById('si-btn-llms-modal'),
			llmsToolDot: document.getElementById('si-llms-tool-dot'),
			btnDigestModal: document.getElementById('si-btn-digest-modal'),
			digestToolDot: document.getElementById('si-digest-tool-dot'),
			reviewNudge: document.getElementById('si-review-nudge'),

			// Modal Elements
			modalLlms: document.getElementById('si-modal-llms'),
			llmsEnabled: document.getElementById('si-llms-enabled'),
			llmsIncludePages: document.getElementById('si-llms-include-pages'),
			llmsIncludePosts: document.getElementById('si-llms-include-posts'),
			llmsCustomNotes: document.getElementById('si-llms-custom-notes'),
			llmsPreview: document.getElementById('si-llms-preview'),
			llmsCopyUrl: document.getElementById('si-llms-copy-url'),
			btnSaveLlms: document.getElementById('si-btn-save-llms'),

			modalDigest: document.getElementById('si-modal-digest'),
			digestEnabled: document.getElementById('si-digest-enabled'),
			digestFrequency: document.getElementById('si-digest-frequency'),
			digestRecipient: document.getElementById('si-digest-recipient'),
			digestNextRun: document.getElementById('si-digest-next-run'),
			btnSaveDigest: document.getElementById('si-btn-save-digest'),
			btnTestDigest: document.getElementById('si-btn-test-digest'),

			modalIdentity: document.getElementById('si-modal-identity'),
			identityBlogname: document.getElementById('si-identity-blogname'),
			identityBlogdesc: document.getElementById('si-identity-blogdesc'),
			btnSaveIdentity: document.getElementById('si-btn-save-identity'),
		};
	}

	/**
	 * Bind event listeners.
	 */
	function bindEvents() {
		// Multi-Select Trigger Toggle
		if (elements.msTrigger) {
			elements.msTrigger.addEventListener('click', function (e) {
				e.stopPropagation();
				toggleMultiSelectPanel();
			});
		}

		// Prevent panel clicks from closing dropdown
		if (elements.msPanel) {
			elements.msPanel.addEventListener('click', function (e) {
				e.stopPropagation();
			});
		}

		// Close dropdown on outside click or Escape
		document.addEventListener('click', function (e) {
			if (state.isDropdownOpen && elements.msWrap && !elements.msWrap.contains(e.target)) {
				closeMultiSelectPanel();
			}
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && state.isDropdownOpen) {
				closeMultiSelectPanel();
			}
		});

		// Master Checkbox: Full Website Audit Toggle
		if (elements.msMasterCheckbox) {
			elements.msMasterCheckbox.addEventListener('change', function () {
				const isChecked = elements.msMasterCheckbox.checked;
				if (isChecked) {
					state.auditMode = 'full_site';
					if (elements.msPageCheckboxes) {
						elements.msPageCheckboxes.forEach(function (cb) {
							cb.checked = true;
						});
					}
				} else {
					state.auditMode = 'multi';
				}
				updateMultiSelectUI();
				syncScopeToServer();
			});
		}

		// Page Checkboxes Change
		if (elements.msPageCheckboxes) {
			elements.msPageCheckboxes.forEach(function (cb) {
				cb.addEventListener('change', function () {
					handlePageCheckboxChange();
					syncScopeToServer();
				});
			});
		}

		// Select All & Clear All in dropdown
		if (elements.msSelectAllBtn) {
			elements.msSelectAllBtn.addEventListener('click', function () {
				if (elements.msMasterCheckbox) elements.msMasterCheckbox.checked = true;
				if (elements.msPageCheckboxes) {
					elements.msPageCheckboxes.forEach(function (cb) { cb.checked = true; });
				}
				state.auditMode = 'full_site';
				updateMultiSelectUI();
				syncScopeToServer();
			});
		}

		if (elements.msClearAllBtn) {
			elements.msClearAllBtn.addEventListener('click', function () {
				if (elements.msMasterCheckbox) elements.msMasterCheckbox.checked = false;
				if (elements.msPageCheckboxes) {
					elements.msPageCheckboxes.forEach(function (cb) { cb.checked = false; });
				}
				state.auditMode = 'multi';
				updateMultiSelectUI();
				syncScopeToServer();
			});
		}

		// Filter input inside dropdown
		if (elements.msSearchInput) {
			elements.msSearchInput.addEventListener('input', function (e) {
				const query = e.target.value.trim().toLowerCase();
				const items = elements.msPanel.querySelectorAll('.si-ms-item.page-item');
				items.forEach(function (item) {
					const searchStr = item.getAttribute('data-search') || '';
					item.style.display = (!query || searchStr.indexOf(query) !== -1) ? 'flex' : 'none';
				});
			});
		}

		// Run Audit button inside dropdown
		if (elements.btnRunMsAudit) {
			elements.btnRunMsAudit.addEventListener('click', function () {
				closeMultiSelectPanel();
				triggerLiveAudit();
			});
		}

		// Recheck Audit Button
		if (elements.btnRecheck) {
			elements.btnRecheck.addEventListener('click', function (e) {
				e.preventDefault();
				triggerLiveAudit();
			});
		}

		// Export Report (Print/PDF)
		if (elements.btnExport) {
			elements.btnExport.addEventListener('click', function (e) {
				e.preventDefault();
				exportReport();
			});
		}

		// JSON Export
		if (elements.btnJson) {
			elements.btnJson.addEventListener('click', function (e) {
				e.preventDefault();
				downloadJsonReport();
			});
		}

		// Category Tabs
		if (elements.categoryTabs) {
			elements.categoryTabs.forEach(function (tab) {
				tab.addEventListener('click', function () {
					elements.categoryTabs.forEach(function (t) { t.classList.remove('active'); });
					tab.classList.add('active');
					state.activeCategory = tab.getAttribute('data-category');
					applyFilters();
				});
			});
		}

		// Status Pills
		if (elements.statusPills) {
			elements.statusPills.forEach(function (pill) {
				pill.addEventListener('click', function () {
					elements.statusPills.forEach(function (p) { p.classList.remove('active'); });
					pill.classList.add('active');
					state.activeStatus = pill.getAttribute('data-status');
					applyFilters();
				});
			});
		}

		// Stat Cards Click to Filter
		if (elements.statCards) {
			elements.statCards.forEach(function (card) {
				card.addEventListener('click', function () {
					const targetStatus = card.getAttribute('data-status-filter');
					if (targetStatus) {
						elements.statusPills.forEach(function (p) {
							if (p.getAttribute('data-status') === targetStatus) {
								p.click();
							}
						});
					}
				});
			});
		}

		// Search Input
		if (elements.searchInput) {
			elements.searchInput.addEventListener('input', function (e) {
				state.searchQuery = e.target.value.trim().toLowerCase();
				applyFilters();
			});
		}

		// Toggle All Button
		if (elements.btnToggleAll) {
			elements.btnToggleAll.addEventListener('click', function () {
				state.isAllExpanded = !state.isAllExpanded;
				toggleAllCheckCards(state.isAllExpanded);
			});
		}

		// Delegate Accordion Header, Quick Fix & Single Re-test Clicks
		if (elements.checksList) {
			elements.checksList.addEventListener('click', function (e) {
				const quickFixBtn = e.target.closest('button.si-btn-quick-fix');
				if (quickFixBtn) {
					e.preventDefault();
					e.stopPropagation();
					handleQuickFixClick(quickFixBtn);
					return;
				}

				const retestBtn = e.target.closest('.si-btn-recheck-single');
				if (retestBtn) {
					e.preventDefault();
					e.stopPropagation();
					handleSingleCheckRecheck(retestBtn);
					return;
				}

				const header = e.target.closest('.si-check-header');
				if (header) {
					const card = header.closest('.si-check-card');
					toggleCardAccordion(card);
				}
			});

			// Keyboard accessibility (Enter/Space on header)
			elements.checksList.addEventListener('keydown', function (e) {
				if (e.target.closest('.si-btn-recheck-single') || e.target.closest('.si-btn-quick-fix')) {
					return;
				}
				if (e.key === 'Enter' || e.key === ' ') {
					const header = e.target.closest('.si-check-header');
					if (header) {
						e.preventDefault();
						const card = header.closest('.si-check-card');
						toggleCardAccordion(card);
					}
				}
			});
		}

		// Modals & Tool Buttons
		bindToolAndModalEvents();
	}

	/**
	 * Toggle Multi-Select Popover Panel.
	 */
	function toggleMultiSelectPanel() {
		if (state.isDropdownOpen) {
			closeMultiSelectPanel();
		} else {
			openMultiSelectPanel();
		}
	}

	function openMultiSelectPanel() {
		state.isDropdownOpen = true;
		if (elements.msWrap) elements.msWrap.classList.add('open');
		if (elements.msTrigger) elements.msTrigger.setAttribute('aria-expanded', 'true');
		if (elements.msPanel) {
			elements.msPanel.style.display = 'block';
			// Prevent panel from clipping outside screen bounds on laptop screens
			const rect = elements.msPanel.getBoundingClientRect();
			if (rect.right > window.innerWidth - 16) {
				elements.msPanel.style.left = 'auto';
				elements.msPanel.style.right = '0';
			} else if (rect.left < 16) {
				elements.msPanel.style.left = '0';
				elements.msPanel.style.right = 'auto';
			}
		}
		if (elements.msSearchInput) {
			setTimeout(function () { elements.msSearchInput.focus(); }, 50);
		}
	}

	function closeMultiSelectPanel() {
		state.isDropdownOpen = false;
		if (elements.msWrap) elements.msWrap.classList.remove('open');
		if (elements.msTrigger) elements.msTrigger.setAttribute('aria-expanded', 'false');
		if (elements.msPanel) elements.msPanel.style.display = 'none';
	}

	/**
	 * Handle page checkbox changes inside the multi-select dropdown.
	 */
	function handlePageCheckboxChange() {
		if (!elements.msPageCheckboxes) return;

		const totalPages  = elements.msPageCheckboxes.length;
		const checkedCbs  = Array.from(elements.msPageCheckboxes).filter(function (cb) { return cb.checked; });
		const checkedCount = checkedCbs.length;

		if (checkedCount === totalPages) {
			state.auditMode = 'full_site';
			if (elements.msMasterCheckbox) elements.msMasterCheckbox.checked = true;
		} else if (checkedCount === 1) {
			state.auditMode = 'single';
			if (elements.msMasterCheckbox) elements.msMasterCheckbox.checked = false;
		} else {
			state.auditMode = 'multi';
			if (elements.msMasterCheckbox) elements.msMasterCheckbox.checked = false;
		}

		updateMultiSelectUI();
	}

	/**
	 * Update Multi-Select labels and counters based on current selection.
	 */
	function updateMultiSelectUI() {
		if (!elements.msPageCheckboxes) return;

		const totalPages = elements.msPageCheckboxes.length;
		const checkedCbs = Array.from(elements.msPageCheckboxes).filter(function (cb) { return cb.checked; });
		const count      = checkedCbs.length;

		state.selectedUrls = checkedCbs.map(function (cb) { return cb.value; });

		if (state.auditMode === 'full_site' || count === totalPages) {
			if (elements.msLabel) elements.msLabel.textContent = config.i18n.fullWebsite || 'Full Website Audit';
			if (elements.msBadge) elements.msBadge.textContent = 'All';
			if (elements.msSelectedSummary) elements.msSelectedSummary.textContent = 'Full website selected (' + totalPages + ' pages)';
		} else if (count === 1) {
			const title = checkedCbs[0].getAttribute('data-title') || 'Single Page';
			if (elements.msLabel) elements.msLabel.textContent = title;
			if (elements.msBadge) elements.msBadge.textContent = '1';
			if (elements.msSelectedSummary) elements.msSelectedSummary.textContent = '1 page selected';
		} else if (count > 1) {
			if (elements.msLabel) elements.msLabel.textContent = count + ' Pages Selected';
			if (elements.msBadge) elements.msBadge.textContent = count;
			if (elements.msSelectedSummary) elements.msSelectedSummary.textContent = count + ' pages selected';
		} else {
			if (elements.msLabel) elements.msLabel.textContent = 'No Pages Selected';
			if (elements.msBadge) elements.msBadge.textContent = '0';
			if (elements.msSelectedSummary) elements.msSelectedSummary.textContent = 'Select at least 1 page';
		}
	}

	/**
	 * Trigger live audit via WP REST API.
	 */
	function triggerLiveAudit() {
		if (state.isAuditing) return;
		state.isAuditing = true;

		// UI Loading State
		setLoadingState(true);
		const auditMsg = (state.auditMode === 'full_site')
			? (config.i18n.runningAudit || 'Running full site audit...')
			: (config.i18n.runningAudit || 'Auditing selected pages...');
		showNotification(auditMsg, 'loading');

		// Resolve request payload
		let payload = {
			mode: state.auditMode,
			urls: state.selectedUrls,
		};

		if (state.auditMode === 'single' && state.selectedUrls.length === 1) {
			payload.url = state.selectedUrls[0];
		} else if (state.auditMode === 'full_site') {
			payload.url = '__full_site__';
		}

		fetch(config.restUrl + 'audit/run', {
			method: 'POST',
			headers: {
				'X-WP-Nonce': config.nonce,
				'Content-Type': 'application/json',
			},
			body: JSON.stringify(payload),
		})
			.then(function (response) {
				if (!response.ok) {
					throw new Error('Server returned HTTP ' + response.status);
				}
				return response.json();
			})
			.then(function (res) {
				if (res && res.success && res.data) {
					state.auditData = res.data;
					renderDashboard(res.data, true);
					showNotification(config.i18n.auditComplete || 'Audit complete!', 'success');
					setTimeout(hideNotification, 3500);
				} else {
					throw new Error(res.message || 'Audit payload malformed');
				}
			})
			.catch(function (err) {
				console.error('SEO Inspector Error:', err);
				showNotification(config.i18n.auditError || 'Audit failed.', 'error');
				setTimeout(hideNotification, 4000);
			})
			.finally(function () {
				state.isAuditing = false;
				setLoadingState(false);
			});
	}

	/**
	 * Toggle loading appearance on action buttons.
	 */
	function setLoadingState(isLoading) {
		if (!elements.btnRecheck) return;

		const label = elements.btnRecheck.querySelector('.si-btn-label');
		const icon = elements.btnRecheck.querySelector('.si-btn-icon');

		if (isLoading) {
			elements.btnRecheck.disabled = true;
			if (label) label.textContent = config.i18n.rechecking || 'Auditing...';
			if (icon) icon.classList.add('si-spin');
		} else {
			elements.btnRecheck.disabled = false;
			if (label) label.textContent = config.i18n.recheckBtn || 'Re-check Audit';
			if (icon) icon.classList.remove('si-spin');
		}
	}

	/**
	 * Render and animate all dashboard components.
	 */
	function renderDashboard(data, animate) {
		if (!data) return;

		// 1. Audit Time
		if (elements.lastAuditTime && data.formatted_date) {
			elements.lastAuditTime.textContent = data.formatted_date;
		}

		// 1b. Audited Scope & Page Metadata
		const scopeLabel = data.scope_label || data.page_name || 'Website Audit';
		if (elements.currentPageName) {
			elements.currentPageName.textContent = scopeLabel;
		}
		if (elements.msLabel) {
			elements.msLabel.textContent = scopeLabel;
		}
		if (elements.msBadge) {
			elements.msBadge.textContent = (data.audit_mode === 'full_site') ? 'All' : (data.scanned_pages_count || 1);
		}
		if (elements.currentPageUrl && data.page_url) {
			elements.currentPageUrl.textContent = data.page_url;
			elements.currentPageUrl.setAttribute('href', data.page_url);
		}

		// 2. Score Dial Animation
		const score = parseInt(data.score, 10) || 0;
		renderScoreDial(score, animate);

		// 3. Grade Pill & Label
		if (elements.gradeBadge && data.grade) {
			elements.gradeBadge.textContent = 'Grade ' + data.grade;
			elements.gradeBadge.className = 'si-grade-pill grade-' + data.grade.charAt(0).toLowerCase();
		}
		if (elements.gradeDesc && data.grade_label) {
			elements.gradeDesc.textContent = data.grade_label;
		}

		// 4. Counts
		animateCounter(elements.passedCount, data.passed_count || 0, animate);
		animateCounter(elements.partialCount, data.partial_count || 0, animate);
		animateCounter(elements.failedCount, data.failed_count || 0, animate);

		// 5. Category Bars
		if (data.category_scores) {
			renderCategoryBars(data.category_scores);
		}

		// 6. Update Checks List
		if (data.checks && Array.isArray(data.checks)) {
			renderChecksList(data.checks, data.page_name, data.page_url);
		}

		// Re-apply any active filters
		applyFilters();
	}

	/**
	 * Render Circular Score Dial.
	 */
	function renderScoreDial(score, animate) {
		const circumference = 314.159; // 2 * pi * 50
		const targetOffset = circumference * (1 - (score / 100));

		if (elements.scoreDialProgress) {
			// Select stroke color based on score band
			let strokeColor = '#0284c7';
			if (score >= 90) strokeColor = '#10b981';
			else if (score >= 80) strokeColor = '#0284c7';
			else if (score >= 70) strokeColor = '#f59e0b';
			else strokeColor = '#ef4444';

			elements.scoreDialProgress.style.stroke = strokeColor;
			elements.scoreDialProgress.style.strokeDashoffset = targetOffset;
		}

		if (elements.scoreValue) {
			animateCounter(elements.scoreValue, score, animate);
		}
	}

	/**
	 * Animate numeric counter value.
	 */
	function animateCounter(element, targetValue, animate) {
		if (!element) return;
		const target = parseInt(targetValue, 10) || 0;

		if (!animate) {
			element.textContent = target;
			return;
		}

		const duration = 800;
		const start = parseInt(element.textContent, 10) || 0;
		const diff = target - start;
		const startTime = performance.now();

		function update(time) {
			const elapsed = time - startTime;
			const progress = Math.min(elapsed / duration, 1);
			// Ease out quad
			const easeProgress = 1 - (1 - progress) * (1 - progress);
			const current = Math.round(start + (diff * easeProgress));

			element.textContent = current;

			if (progress < 1) {
				requestAnimationFrame(update);
			} else {
				element.textContent = target;
			}
		}

		requestAnimationFrame(update);
	}

	/**
	 * Update Category progress bars and scores.
	 */
	function renderCategoryBars(catScores) {
		const cats = ['usability', 'accessibility', 'seo', 'geo_ai'];
		cats.forEach(function (cat) {
			const data = catScores[cat];
			if (!data) return;

			const scoreEl = document.getElementById('score-val-' + cat);
			const fillEl = document.getElementById('bar-fill-' + cat);

			if (scoreEl) {
				scoreEl.textContent = data.score_10 + '/10';
			}
			if (fillEl) {
				fillEl.style.width = data.percentage + '%';
				// Tint category progress bars
				if (data.percentage >= 80) {
					fillEl.style.background = 'linear-gradient(90deg, #10b981 0%, #34d399 100%)';
				} else if (data.percentage >= 60) {
					fillEl.style.background = 'linear-gradient(90deg, #0284c7 0%, #38bdf8 100%)';
				} else {
					fillEl.style.background = 'linear-gradient(90deg, #f59e0b 0%, #fbbf24 100%)';
				}
			}
		});
	}

	/**
	 * Re-render Checks List items dynamically.
	 */
	function renderChecksList(checks, defaultPageName, defaultPageUrl) {
		if (!elements.checksList) return;

		let html = '';

		checks.forEach(function (c) {
			const checkId = escapeHtml(c.id || '');
			const status = c.status || 'fail';
			const cat = c.category || 'seo';
			const catLabel = c.category_label || cat;
			const impact = c.impact || 'medium';
			const title = escapeHtml(c.title || '');
			const summary = escapeHtml(c.summary || '');
			const details = nl2br(c.details || '');
			const rec = nl2br(c.recommendation || '');
			const pageName      = escapeHtml(c.page_name || defaultPageName || config.currentPageName || 'Website');
			const pageUrl       = escapeHtml(c.page_url || defaultPageUrl || config.targetUrl || config.siteUrl || '');
			const affectedPages = c.affected_pages || [];
			const totalScanned  = c.total_scanned_pages || 1;

			let badgeIcon = '';
			if (status === 'pass') {
				badgeIcon = '<span class="si-status-badge pass" title="Passed Check (Score 1.0)"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg></span>';
			} else if (status === 'partial') {
				badgeIcon = '<span class="si-status-badge partial" title="Partial Warning (Score 0.5)"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg></span>';
			} else {
				badgeIcon = '<span class="si-status-badge fail" title="Failed Check (Score 0.0)"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg></span>';
			}

			// Render Page Scope or Affected Pages section
			let pageScopeHtml = '';
			if (affectedPages && affectedPages.length > 0) {
				let affectedItemsHtml = '';
				affectedPages.forEach(function (ap) {
					const apStatus = ap.status || 'fail';
					const apName = escapeHtml(ap.page_name || 'Webpage');
					const apUrl = escapeHtml(ap.page_url || '');
					const apSnippet = ap.snippet ? escapeHtml(ap.snippet) : '';
					const snippetHtml = apSnippet ? `<div class="si-item-snippet">${apSnippet}</div>` : '';

					affectedItemsHtml += `
						<div class="si-affected-item status-${apStatus}">
							<div class="si-affected-item-meta">
								<span class="si-item-status-dot ${apStatus}"></span>
								<strong class="si-item-page-name">${apName}</strong>
								<span class="si-page-sep">&bull;</span>
								<a href="${apUrl}" target="_blank" rel="noopener noreferrer" class="si-page-url-link">
									<span>${apUrl}</span>
									<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
								</a>
							</div>
							${snippetHtml}
						</div>
					`;
				});

				pageScopeHtml = `
					<div class="si-affected-pages-section">
						<div class="si-affected-header">
							<span class="si-affected-badge">
								<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
								<strong>Affected Pages (${affectedPages.length} of ${totalScanned} scanned):</strong>
							</span>
						</div>
						<div class="si-affected-list">
							${affectedItemsHtml}
						</div>
					</div>
				`;
			} else if (totalScanned > 1) {
				pageScopeHtml = `
					<div class="si-passed-scope-chip">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
						<span>Passed across all ${totalScanned} audited pages on your website.</span>
					</div>
				`;
			} else {
				pageScopeHtml = `
					<div class="si-page-location-chip">
						<span class="si-page-label">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
							<strong>Page:</strong>
							<span class="si-chip-page-name">${pageName}</span>
						</span>
						<span class="si-page-sep">&bull;</span>
						<a href="${pageUrl}" target="_blank" rel="noopener noreferrer" class="si-page-url-link" title="Open audited page in a new browser tab">
							<span>${pageUrl}</span>
							<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
						</a>
					</div>
				`;
			}

			html += `
				<div class="si-check-card status-${status}"
					 data-check-id="${checkId}"
					 data-category="${cat}"
					 data-status="${status}"
					 data-search="${(title + ' ' + summary + ' ' + catLabel + ' ' + pageName).toLowerCase()}">
					<div class="si-check-header" tabindex="0" role="button" aria-expanded="false">
						<div class="si-check-status-col">${badgeIcon}</div>
						<div class="si-check-info-col">
							<div class="si-check-title-row">
								<h3 class="si-check-title">${title}</h3>
								<span class="si-badge-cat cat-${cat}">${catLabel}</span>
								<span class="si-badge-impact impact-${impact}">${impact.charAt(0).toUpperCase() + impact.slice(1)} Impact</span>
							</div>
							<p class="si-check-summary">${summary}</p>
						</div>
						<div class="si-check-actions-col">
							<button type="button" class="si-btn-recheck-single" data-check-id="${checkId}" title="${escapeHtml(config.i18n && config.i18n.retestBtn ? config.i18n.retestBtn : 'Re-test')}">
								<svg class="si-recheck-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
								<span class="si-recheck-text">${escapeHtml(config.i18n && config.i18n.retestBtn ? config.i18n.retestBtn : 'Re-test')}</span>
							</button>
						</div>
						<div class="si-check-toggle-col">
							<svg class="si-chevron-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="6 9 12 15 18 9"></polyline>
							</svg>
						</div>
					</div>
					<div class="si-check-body" style="display: none;">
						${pageScopeHtml}
						<div class="si-check-detail-grid">
							<div class="si-detail-block findings-block">
								<div class="si-detail-heading">
									<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
									Detected Findings &amp; Evidence
								</div>
								<div class="si-detail-content"><p class="si-findings-text">${details}</p></div>
							</div>
							<div class="si-detail-block rec-block">
								<div class="si-detail-heading">
									<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
									Actionable Recommendation
								</div>
								<div class="si-detail-content"><p class="si-rec-text">${rec}</p></div>
							</div>
						</div>
						<div class="si-check-footer-bar">
							<span class="si-check-footer-hint">Fixed this issue? Click Re-test to verify immediately without scanning the entire site.</span>
							<div class="si-check-footer-btns">
								${buildQuickFixHtml(c)}
								<button type="button" class="si-btn-recheck-single si-btn-recheck-footer" data-check-id="${checkId}" title="${escapeHtml(config.i18n && config.i18n.retestBtn ? config.i18n.retestBtn : 'Re-test')}">
									<svg class="si-recheck-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
									<span class="si-recheck-text">${escapeHtml(config.i18n && config.i18n.retestIssue ? config.i18n.retestIssue : 'Re-test Issue')}</span>
								</button>
							</div>
						</div>
					</div>
				</div>
			`;
		});

		elements.checksList.innerHTML = html;
	}

	/**
	 * Toggle individual accordion card open/close.
	 */
	function toggleCardAccordion(card) {
		if (!card) return;
		const body = card.querySelector('.si-check-body');
		const header = card.querySelector('.si-check-header');
		const isOpen = card.classList.contains('open');

		if (isOpen) {
			card.classList.remove('open');
			if (body) body.style.display = 'none';
			if (header) header.setAttribute('aria-expanded', 'false');
		} else {
			card.classList.add('open');
			if (body) body.style.display = 'block';
			if (header) header.setAttribute('aria-expanded', 'true');
		}
	}

	/**
	 * Expand or collapse all cards.
	 */
	function toggleAllCheckCards(shouldExpand) {
		const cards = elements.checksList.querySelectorAll('.si-check-card');
		cards.forEach(function (card) {
			const body = card.querySelector('.si-check-body');
			const header = card.querySelector('.si-check-header');

			if (shouldExpand) {
				card.classList.add('open');
				if (body) body.style.display = 'block';
				if (header) header.setAttribute('aria-expanded', 'true');
			} else {
				card.classList.remove('open');
				if (body) body.style.display = 'none';
				if (header) header.setAttribute('aria-expanded', 'false');
			}
		});

		if (elements.toggleAllText) {
			elements.toggleAllText.textContent = shouldExpand ? 'Collapse All' : 'Expand All';
		}
	}

	/**
	 * Apply active Category, Status, and Search text filters.
	 */
	function applyFilters() {
		const cards = elements.checksList.querySelectorAll('.si-check-card');
		let visibleCount = 0;

		cards.forEach(function (card) {
			const cardCat = card.getAttribute('data-category');
			const cardStatus = card.getAttribute('data-status');
			const cardSearch = card.getAttribute('data-search') || '';

			const matchCat = (state.activeCategory === 'all' || state.activeCategory === cardCat);
			const matchStatus = (state.activeStatus === 'all' || state.activeStatus === cardStatus);
			const matchSearch = (!state.searchQuery || cardSearch.indexOf(state.searchQuery) !== -1);

			if (matchCat && matchStatus && matchSearch) {
				card.style.display = 'block';
				visibleCount++;
			} else {
				card.style.display = 'none';
			}
		});
	}

	/**
	 * Export clean printable report / Trigger browser print dialog.
	 */
	function exportReport() {
		// Expand all visible cards so full details show on print/PDF
		toggleAllCheckCards(true);
		showNotification(config.i18n.exporting || 'Preparing report preview...', 'info');

		setTimeout(function () {
			hideNotification();
			window.print();
			maybeShowReviewNudge();
		}, 600);
	}

	/**
	 * Export raw audit payload as a downloadable JSON file.
	 */
	function downloadJsonReport() {
		if (!state.auditData) {
			alert('No audit data available to download.');
			return;
		}

		const dataStr = 'data:text/json;charset=utf-8,' + encodeURIComponent(JSON.stringify(state.auditData, null, 2));
		const downloadAnchor = document.createElement('a');
		const dateStamp = new Date().toISOString().slice(0, 10);

		downloadAnchor.setAttribute('href', dataStr);
		downloadAnchor.setAttribute('download', 'zhs-site-audit-' + dateStamp + '.json');
		document.body.appendChild(downloadAnchor);
		downloadAnchor.click();
		downloadAnchor.remove();
		setTimeout(maybeShowReviewNudge, 1200);
	}

	/**
	 * Show notification banner.
	 */
	function showNotification(message, type) {
		if (!elements.banner || !elements.bannerMsg) return;

		elements.bannerMsg.textContent = message;
		elements.banner.style.display = 'flex';

		const icon = elements.banner.querySelector('.si-notification-icon');
		if (icon) {
			if (type === 'loading') {
				icon.innerHTML = '<svg class="si-spin" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 12a9 9 0 1 1-6.219-8.56"></path></svg>';
				icon.style.color = '#38bdf8';
			} else if (type === 'success') {
				icon.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>';
				icon.style.color = '#34d399';
			} else if (type === 'error') {
				icon.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>';
				icon.style.color = '#f87171';
			} else {
				icon.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>';
				icon.style.color = '#94a3b8';
			}
		}
	}

	/**
	 * Hide notification banner.
	 */
	function hideNotification() {
		if (elements.banner) {
			elements.banner.style.display = 'none';
		}
	}


	/**
	 * Handle re-checking a single diagnostic issue on demand.
	 */
	function handleSingleCheckRecheck(button) {
		const checkId = button.getAttribute('data-check-id');
		if (!checkId) return;

		const card = button.closest('.si-check-card') || document.querySelector(`.si-check-card[data-check-id="${checkId}"]`);
		const allButtonsForCheck = card ? card.querySelectorAll('.si-btn-recheck-single') : [button];

		// Set button loading state
		allButtonsForCheck.forEach(function (btn) {
			btn.disabled = true;
			const icon = btn.querySelector('.si-recheck-icon');
			const label = btn.querySelector('.si-recheck-text');
			if (icon) icon.classList.add('si-spin');
			if (label) label.textContent = config.i18n.retesting || 'Testing...';
		});

		// Resolve request payload
		const payload = {
			check_id: checkId,
			mode: state.auditMode,
			urls: state.selectedUrls,
		};

		if (state.auditMode === 'single' && state.selectedUrls.length === 1) {
			payload.url = state.selectedUrls[0];
		} else if (state.auditMode === 'full_site') {
			payload.url = '__full_site__';
		}

		fetch(config.restUrl + 'audit/recheck-single', {
			method: 'POST',
			headers: {
				'X-WP-Nonce': config.nonce,
				'Content-Type': 'application/json',
			},
			body: JSON.stringify(payload),
		})
			.then(function (response) {
				if (!response.ok) {
					throw new Error('Server returned HTTP ' + response.status);
				}
				return response.json();
			})
			.then(function (res) {
				if (res && res.success && res.data) {
					updateSingleCheckUI(checkId, res.data, card);
				} else {
					throw new Error((res && res.message) ? res.message : 'Re-test response invalid');
				}
			})
			.catch(function (err) {
				console.error('SEO Inspector Re-test Error:', err);
				showNotification(config.i18n.auditError || 'Re-test failed. Please try again.', 'error');
				setTimeout(hideNotification, 4000);
			})
			.finally(function () {
				// Reset button loading state
				allButtonsForCheck.forEach(function (btn) {
					btn.disabled = false;
					const icon = btn.querySelector('.si-recheck-icon');
					const label = btn.querySelector('.si-recheck-text');
					if (icon) icon.classList.remove('si-spin');
					const isFooter = btn.classList.contains('si-btn-recheck-footer');
					if (label) {
						label.textContent = isFooter
							? (config.i18n.retestIssue || 'Re-test Issue')
							: (config.i18n.retestBtn || 'Re-test');
					}
				});
			});
	}

	/**
	 * Update an individual check card and dashboard counters after a single re-test.
	 */
	function updateSingleCheckUI(checkId, data, card) {
		if (!data || !data.check) return;

		const check = data.check;
		const prevStatus = card ? card.getAttribute('data-status') : '';
		const newStatus = check.status || 'fail';

		// Update in-memory state
		if (data.audit_data) {
			state.auditData = data.audit_data;
		} else if (state.auditData && Array.isArray(state.auditData.checks)) {
			let found = false;
			for (let i = 0; i < state.auditData.checks.length; i++) {
				if (state.auditData.checks[i].id === checkId) {
					state.auditData.checks[i] = check;
					found = true;
					break;
				}
			}
			if (!found) state.auditData.checks.push(check);
			if (typeof data.overall_score !== 'undefined') state.auditData.score = data.overall_score;
			if (data.grade) state.auditData.grade = data.grade;
			if (data.grade_label) state.auditData.grade_label = data.grade_label;
			if (typeof data.passed_count !== 'undefined') state.auditData.passed_count = data.passed_count;
			if (typeof data.partial_count !== 'undefined') state.auditData.partial_count = data.partial_count;
			if (typeof data.failed_count !== 'undefined') state.auditData.failed_count = data.failed_count;
			if (data.category_scores) state.auditData.category_scores = data.category_scores;
		}

		// Update card in DOM if found
		if (card) {
			// Update status classes
			card.classList.remove('status-pass', 'status-partial', 'status-fail');
			card.classList.add('status-' + newStatus);
			card.setAttribute('data-status', newStatus);

			// Update search attribute
			const titleText = check.title || '';
			const summaryText = check.summary || '';
			const catLabel = check.category_label || check.category || '';
			const pageName = check.page_name || '';
			card.setAttribute('data-search', (titleText + ' ' + summaryText + ' ' + catLabel + ' ' + pageName).toLowerCase());

			// Update status badge icon
			const statusCol = card.querySelector('.si-check-status-col');
			if (statusCol) {
				let badgeHtml = '';
				if (newStatus === 'pass') {
					badgeHtml = '<span class="si-status-badge pass" title="Passed Check (Score 1.0)"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg></span>';
				} else if (newStatus === 'partial') {
					badgeHtml = '<span class="si-status-badge partial" title="Partial Warning (Score 0.5)"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg></span>';
				} else {
					badgeHtml = '<span class="si-status-badge fail" title="Failed Check (Score 0.0)"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg></span>';
				}
				statusCol.innerHTML = badgeHtml;
			}

			// Update summary text
			const summaryEl = card.querySelector('.si-check-summary');
			if (summaryEl) {
				summaryEl.textContent = check.summary || '';
			}

			// Update findings and recommendation in body
			const findingsEl = card.querySelector('.si-findings-text');
			if (findingsEl) {
				findingsEl.innerHTML = nl2br(check.details || '');
			}

			const recEl = card.querySelector('.si-rec-text');
			if (recEl) {
				recEl.innerHTML = nl2br(check.recommendation || '');
			}

			// Refresh contextual Quick Fix button inside card footer
			const footerBtns = card.querySelector('.si-check-footer-btns');
			if (footerBtns) {
				const existingQf = footerBtns.querySelector('.si-btn-quick-fix');
				if (existingQf) existingQf.remove();
				const qfHtml = buildQuickFixHtml(check);
				if (qfHtml) {
					footerBtns.insertAdjacentHTML('afterbegin', qfHtml);
				}
			}

			// Trigger success celebration pulse if status improved to pass
			if (newStatus === 'pass' && prevStatus !== 'pass') {
				card.classList.add('si-pulse-success');
				setTimeout(function () {
					card.classList.remove('si-pulse-success');
				}, 2200);
				showNotification(check.title + ': ' + (config.i18n.issueResolved || 'Resolved! Check passed successfully.'), 'success');
			} else if (newStatus === 'pass') {
				showNotification(check.title + ': ' + (config.i18n.issueResolved || 'Verified! Still passing.'), 'success');
			} else {
				showNotification(check.title + ': ' + (config.i18n.issueStillDetected || 'Issue still detected.'), 'warning');
			}
			setTimeout(hideNotification, 3500);
		}

		// Update Overall Score, Grade, and Counts
		if (typeof data.overall_score !== 'undefined') {
			renderScoreDial(data.overall_score, true);
		}
		if (elements.gradeBadge && data.grade) {
			elements.gradeBadge.textContent = data.grade;
			elements.gradeBadge.className = 'si-grade-badge grade-' + data.grade.toLowerCase().replace('+', '-plus');
		}
		if (elements.gradeDesc && data.grade_label) {
			elements.gradeDesc.textContent = data.grade_label;
		}
		if (elements.passedCount && typeof data.passed_count !== 'undefined') {
			elements.passedCount.textContent = data.passed_count;
		}
		if (elements.partialCount && typeof data.partial_count !== 'undefined') {
			elements.partialCount.textContent = data.partial_count;
		}
		if (elements.failedCount && typeof data.failed_count !== 'undefined') {
			elements.failedCount.textContent = data.failed_count;
		}

		// Update Category Progress Bars
		if (data.category_scores) {
			renderCategoryBars(data.category_scores);
		}

		// Re-apply active status filter if currently filtered
		if (state.activeStatus !== 'all') {
			applyFilters();
		}
	}


	let syncScopeTimer = null;
	/**
	 * Persist active audit scope into localStorage and WordPress database.
	 */
	function syncScopeToServer() {
		try {
			localStorage.setItem('zhs_audit_active_scope', JSON.stringify({
				mode: state.auditMode,
				urls: state.selectedUrls,
			}));
		} catch (e) {}

		if (syncScopeTimer) clearTimeout(syncScopeTimer);
		syncScopeTimer = setTimeout(function () {
			fetch(config.restUrl + 'audit/scope', {
				method: 'POST',
				headers: {
					'X-WP-Nonce': config.nonce,
					'Content-Type': 'application/json',
				},
				body: JSON.stringify({
					mode: state.auditMode,
					urls: state.selectedUrls,
					url: (state.auditMode === 'single' && state.selectedUrls.length === 1) ? state.selectedUrls[0] : '',
				}),
			}).catch(function (err) {
				console.warn('SEO Inspector Scope Sync:', err);
			});
		}, 300);
	}

	/**
	 * Build contextual Quick Fix markup for a check card.
	 */
	function buildQuickFixHtml(check) {
		if (!check || check.status === 'pass' || !check.quick_fix) {
			return '';
		}
		const qf = check.quick_fix;
		const fixId = escapeHtml(qf.id || '');
		const checkId = escapeHtml(check.id || '');
		if (qf.id === 'alt_text_helper' && config.altHelper && config.altHelper.url) {
			return `<a href="${escapeHtml(config.altHelper.url)}" target="_blank" rel="noopener noreferrer" class="si-btn-quick-fix is-helper" title="Fix missing alt attributes automatically with ZHS AI Alt Text Generator"><span>${escapeHtml(config.altHelper.label || qf.label || 'Auto-Fix Alt Text')}</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg></a>`;
		}
		const fixType = escapeHtml(qf.type || 'action');
		const fixModal = escapeHtml(qf.modal || '');
		const fixLabel = escapeHtml(qf.label || 'Quick Fix');
		return `<button type="button" class="si-btn-quick-fix" data-fix-id="${fixId}" data-fix-type="${fixType}" data-fix-modal="${fixModal}" data-check-id="${checkId}"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg><span class="si-qf-text">${fixLabel}</span></button>`;
	}

	/**
	 * Bind modal, tool bar, quick fix, digest, and review prompt events.
	 */
	function bindToolAndModalEvents() {
		if (elements.btnLlmsModal) {
			elements.btnLlmsModal.addEventListener('click', function () {
				openModal(elements.modalLlms);
				refreshLlmsModalData();
			});
		}

		if (elements.btnDigestModal) {
			elements.btnDigestModal.addEventListener('click', function () {
				openModal(elements.modalDigest);
			});
		}

		document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const target = document.getElementById(btn.getAttribute('data-close-modal'));
				closeModal(target);
			});
		});

		[elements.modalLlms, elements.modalDigest, elements.modalIdentity].forEach(function (backdrop) {
			if (!backdrop) return;
			backdrop.addEventListener('click', function (e) {
				if (e.target === backdrop) {
					closeModal(backdrop);
				}
			});
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				[elements.modalLlms, elements.modalDigest, elements.modalIdentity].forEach(closeModal);
			}
		});

		if (elements.llmsCopyUrl) {
			elements.llmsCopyUrl.addEventListener('click', function () {
				const url = (config.llmsStatus && config.llmsStatus.url) ? config.llmsStatus.url : (config.siteUrl + 'llms.txt');
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(url).then(function () {
						showNotification((config.i18n && config.i18n.copiedUrl) || 'Copied /llms.txt URL!', 'success');
						setTimeout(hideNotification, 2500);
					}).catch(function () {});
				}
			});
		}

		if (elements.btnSaveLlms) {
			elements.btnSaveLlms.addEventListener('click', handleSaveLlmsSettings);
		}
		if (elements.btnSaveDigest) {
			elements.btnSaveDigest.addEventListener('click', handleSaveDigestSettings);
		}
		if (elements.btnTestDigest) {
			elements.btnTestDigest.addEventListener('click', handleSendTestDigest);
		}
		if (elements.btnSaveIdentity) {
			elements.btnSaveIdentity.addEventListener('click', handleSaveIdentityFix);
		}

		if (elements.reviewNudge) {
			elements.reviewNudge.querySelectorAll('.si-review-dismiss').forEach(function (btn) {
				btn.addEventListener('click', function () {
					dismissReviewNudge(btn.getAttribute('data-review-action') || 'dismissed');
				});
			});
			const reviewLink = document.getElementById('si-btn-leave-review');
			if (reviewLink) {
				reviewLink.addEventListener('click', function () {
					dismissReviewNudge('dismissed');
				});
			}
		}
	}

	function openModal(modal) {
		if (modal) modal.style.display = 'flex';
	}

	function closeModal(modal) {
		if (modal) modal.style.display = 'none';
	}

	function refreshLlmsModalData() {
		fetch(config.restUrl + 'llms-txt', {
			headers: { 'X-WP-Nonce': config.nonce },
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success && res.data) {
					config.llmsStatus = res.data;
					if (elements.llmsEnabled) elements.llmsEnabled.checked = !!res.data.enabled;
					if (elements.llmsIncludePages) elements.llmsIncludePages.checked = !!res.data.include_pages;
					if (elements.llmsIncludePosts) elements.llmsIncludePosts.checked = !!res.data.include_posts;
					if (elements.llmsCustomNotes) elements.llmsCustomNotes.value = res.data.custom_notes || '';
					if (elements.llmsPreview) elements.llmsPreview.textContent = res.data.preview_markdown || '';
				}
			})
			.catch(function () {});
	}

	function handleSaveLlmsSettings() {
		const btn = elements.btnSaveLlms;
		const origText = btn.textContent;
		btn.disabled = true;
		btn.textContent = (config.i18n && config.i18n.savingSettings) || 'Saving...';

		fetch(config.restUrl + 'llms-txt', {
			method: 'POST',
			headers: {
				'X-WP-Nonce': config.nonce,
				'Content-Type': 'application/json',
			},
			body: JSON.stringify({
				enabled: elements.llmsEnabled ? elements.llmsEnabled.checked : true,
				include_pages: elements.llmsIncludePages ? elements.llmsIncludePages.checked : true,
				include_posts: elements.llmsIncludePosts ? elements.llmsIncludePosts.checked : true,
				custom_notes: elements.llmsCustomNotes ? elements.llmsCustomNotes.value : '',
			}),
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success && res.data) {
					config.llmsStatus = res.data;
					if (elements.llmsPreview) elements.llmsPreview.textContent = res.data.preview_markdown || '';
					if (elements.llmsToolDot) {
						elements.llmsToolDot.classList.toggle('active', !!res.data.enabled || !!res.data.has_physical);
					}
					if (res.recheck_data) {
						const card = document.querySelector('.si-check-card[data-check-id="check_llms_txt"]');
						updateSingleCheckUI('check_llms_txt', res.recheck_data, card);
					} else {
						showNotification(res.message || '/llms.txt updated!', 'success');
						setTimeout(hideNotification, 3000);
					}
					closeModal(elements.modalLlms);
				}
			})
			.catch(function (err) {
				showNotification('Failed saving /llms.txt: ' + err.message, 'error');
			})
			.finally(function () {
				btn.disabled = false;
				btn.textContent = origText;
			});
	}

	function handleQuickFixClick(button) {
		const fixId = button.getAttribute('data-fix-id');
		const fixType = button.getAttribute('data-fix-type');
		const fixModal = button.getAttribute('data-fix-modal');
		const checkId = button.getAttribute('data-check-id');

		if (fixType === 'modal') {
			if (fixModal === 'llms') {
				openModal(elements.modalLlms);
				refreshLlmsModalData();
			} else if (fixModal === 'identity') {
				if (elements.modalIdentity) {
					elements.modalIdentity.setAttribute('data-source-check-id', checkId || 'check_title_tag');
				}
				openModal(elements.modalIdentity);
			}
			return;
		}

		const labelEl = button.querySelector('.si-qf-text');
		const origLabel = labelEl ? labelEl.textContent : '';
		button.disabled = true;
		if (labelEl) labelEl.textContent = (config.i18n && config.i18n.applyingFix) || 'Applying fix...';

		executeQuickFixRequest({
			fix_id: fixId,
			source_check_id: checkId,
			mode: state.auditMode,
			urls: state.selectedUrls,
			url: (state.auditMode === 'single' && state.selectedUrls.length === 1) ? state.selectedUrls[0] : '',
		})
			.catch(function (err) {
				showNotification('Quick fix failed: ' + err.message, 'error');
			})
			.finally(function () {
				button.disabled = false;
				if (labelEl) labelEl.textContent = origLabel;
			});
	}

	function handleSaveIdentityFix() {
		const btn = elements.btnSaveIdentity;
		const origText = btn.textContent;
		btn.disabled = true;
		btn.textContent = (config.i18n && config.i18n.applyingFix) || 'Applying...';

		executeQuickFixRequest({
			fix_id: 'update_site_identity',
			blogname: elements.identityBlogname ? elements.identityBlogname.value : '',
			blogdescription: elements.identityBlogdesc ? elements.identityBlogdesc.value : '',
			source_check_id: elements.modalIdentity ? elements.modalIdentity.getAttribute('data-source-check-id') : 'check_title_tag',
			mode: state.auditMode,
			urls: state.selectedUrls,
		})
			.then(function (ok) {
				if (ok) closeModal(elements.modalIdentity);
			})
			.catch(function (err) {
				showNotification('Failed updating identity: ' + err.message, 'error');
			})
			.finally(function () {
				btn.disabled = false;
				btn.textContent = origText;
			});
	}

	function executeQuickFixRequest(payload) {
		return fetch(config.restUrl + 'quick-fix', {
			method: 'POST',
			headers: {
				'X-WP-Nonce': config.nonce,
				'Content-Type': 'application/json',
			},
			body: JSON.stringify(payload),
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.success || !res.data) {
					throw new Error((res && res.message) ? res.message : 'Quick fix rejected');
				}
				const d = res.data;
				if (d.llms_status) {
					config.llmsStatus = d.llms_status;
					if (elements.llmsToolDot) {
						elements.llmsToolDot.classList.toggle('active', !!d.llms_status.enabled || !!d.llms_status.has_physical);
					}
				}
				if (d.secondary_checks) {
					Object.keys(d.secondary_checks).forEach(function (cid) {
						if (d.secondary_checks[cid]) {
							const c = document.querySelector(`.si-check-card[data-check-id="${cid}"]`);
							updateSingleCheckUI(cid, d.secondary_checks[cid], c);
						}
					});
				} else if (d.recheck_data && d.check_id) {
					const card = document.querySelector(`.si-check-card[data-check-id="${d.check_id}"]`);
					updateSingleCheckUI(d.check_id, d.recheck_data, card);
				}
				if (res.message) {
					showNotification(res.message, 'success');
					setTimeout(hideNotification, 3500);
				}
				return true;
			});
	}

	function handleSaveDigestSettings() {
		const btn = elements.btnSaveDigest;
		const origText = btn.textContent;
		btn.disabled = true;
		btn.textContent = (config.i18n && config.i18n.savingSettings) || 'Saving...';

		fetch(config.restUrl + 'digest', {
			method: 'POST',
			headers: {
				'X-WP-Nonce': config.nonce,
				'Content-Type': 'application/json',
			},
			body: JSON.stringify({
				enabled: elements.digestEnabled ? elements.digestEnabled.checked : false,
				frequency: elements.digestFrequency ? elements.digestFrequency.value : 'monthly',
				recipient: elements.digestRecipient ? elements.digestRecipient.value : '',
			}),
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.success || !res.data) {
					throw new Error((res && res.message) ? res.message : 'Unable to save schedule');
				}
				config.digestStatus = res.data;
				if (elements.digestToolDot) {
					elements.digestToolDot.classList.toggle('active', !!res.data.enabled);
				}
				if (elements.digestNextRun) {
					elements.digestNextRun.textContent = res.data.next_scheduled
						? ('Next scheduled report: ' + res.data.next_scheduled)
						: 'Schedule status: Currently paused.';
				}
				showNotification(res.message || 'Health digest saved!', 'success');
				setTimeout(hideNotification, 3000);
				closeModal(elements.modalDigest);
			})
			.catch(function (err) {
				showNotification(err.message, 'error');
			})
			.finally(function () {
				btn.disabled = false;
				btn.textContent = origText;
			});
	}

	function handleSendTestDigest() {
		const btn = elements.btnTestDigest;
		const origText = btn.textContent;
		btn.disabled = true;
		btn.textContent = (config.i18n && config.i18n.sendingTestEmail) || 'Sending...';

		fetch(config.restUrl + 'digest/test', {
			method: 'POST',
			headers: {
				'X-WP-Nonce': config.nonce,
				'Content-Type': 'application/json',
			},
			body: JSON.stringify({
				recipient: elements.digestRecipient ? elements.digestRecipient.value : '',
			}),
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.success) {
					throw new Error((res && res.message) ? res.message : 'Mail delivery failed');
				}
				showNotification(res.message || 'Test digest email sent!', 'success');
				setTimeout(hideNotification, 4000);
			})
			.catch(function (err) {
				showNotification(err.message, 'error');
			})
			.finally(function () {
				btn.disabled = false;
				btn.textContent = origText;
			});
	}

	function maybeShowReviewNudge() {
		if (!config.showReviewNudge || !elements.reviewNudge) return;
		elements.reviewNudge.style.display = 'flex';
	}

	function dismissReviewNudge(status) {
		config.showReviewNudge = false;
		if (elements.reviewNudge) {
			elements.reviewNudge.style.display = 'none';
		}
		fetch(config.restUrl + 'review-dismiss', {
			method: 'POST',
			headers: {
				'X-WP-Nonce': config.nonce,
				'Content-Type': 'application/json',
			},
			body: JSON.stringify({ status: status }),
		}).catch(function () {});
	}

	/**
	 * Escape HTML entities.
	 */
	function escapeHtml(str) {
		if (typeof str !== 'string') {
			str = String(str || '');
		}
		const div = document.createElement('div');
		div.textContent = str;
		return div.innerHTML;
	}

	/**
	 * Convert newlines to HTML <br> tags safely.
	 */
	function nl2br(str) {
		if (!str) return '';
		return escapeHtml(str).replace(/(?:\r\n|\r|\n)/g, '<br>');
	}

	// Initialize on DOM Ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
