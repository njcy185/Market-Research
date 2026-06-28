/**
 * 市场调研系统 - 前端脚本
 */

document.addEventListener('DOMContentLoaded', function () {

    // ==============================
    // 多步骤导航（分页问卷）
    // ==============================
    var surveyForm = document.getElementById('surveyForm');
    if (!surveyForm) return; // 无表单则退出

    var useStepper = surveyForm.getAttribute('data-use-stepper') === '1';

    if (useStepper) {
        var stepItems = document.querySelectorAll('.step-item');
        var totalSteps = document.querySelectorAll('.form-step').length;
        var currentStep = 0;

        // 步骤按钮点击 — 使用事件委托确保动态按钮也能响应
        surveyForm.addEventListener('click', function (e) {
            var btn = e.target.closest('.step-next-btn');
            if (btn) {
                e.preventDefault();
                var goto = parseInt(btn.getAttribute('data-goto'));
                if (!isNaN(goto) && validateCurrentStep()) {
                    goToStep(goto);
                }
                return;
            }
            btn = e.target.closest('.step-prev-btn');
            if (btn) {
                e.preventDefault();
                var goto = parseInt(btn.getAttribute('data-goto'));
                if (!isNaN(goto)) {
                    goToStep(goto);
                }
                return;
            }
        });

        // 步骤指示器点击（允许回退到已完成步骤）
        stepItems.forEach(function (item) {
            item.addEventListener('click', function () {
                var target = parseInt(this.getAttribute('data-step'));
                if (!isNaN(target) && target <= currentStep) {
                    goToStep(target);
                }
            });
        });

        function validateCurrentStep() {
            var steps = document.querySelectorAll('.form-step');
            var currentEl = steps[currentStep];
            if (!currentEl) return true;

            var requiredInputs = currentEl.querySelectorAll('input[required], textarea[required], select[required]');
            var valid = true;
            var firstError = null;

            // 重置样式
            currentEl.querySelectorAll('input, textarea, select').forEach(function (el) {
                el.style.borderColor = '';
                el.style.outline = '';
            });
            currentEl.querySelectorAll('.radio-group').forEach(function (g) {
                g.style.outline = '';
            });

            requiredInputs.forEach(function (input) {
                if (input.type === 'radio') {
                    var name = input.name;
                    var checked = currentEl.querySelector('input[name="' + CSS.escape(name) + '"]:checked');
                    if (!checked) {
                        valid = false;
                        var group = input.closest('.radio-group');
                        if (group) group.style.outline = '2px solid #e53935';
                        if (!firstError) firstError = input;
                    }
                } else if (input.type === 'checkbox' && input.closest('.agreement-check')) {
                    if (!input.checked) {
                        valid = false;
                        input.style.outline = '2px solid #e53935';
                        if (!firstError) firstError = input;
                    }
                } else if (input.type === 'file') {
                    // 检查是否有未删除的已有文件
                    var existingItems = currentEl.querySelectorAll('.existing-file-item:not(.deleted)');
                    if (existingItems.length === 0 && (!input.files || input.files.length === 0)) {
                        valid = false;
                        input.style.borderColor = '#e53935';
                        if (!firstError) firstError = input;
                    }
                } else {
                    if (!input.value.trim()) {
                        valid = false;
                        input.style.borderColor = '#e53935';
                        if (!firstError) firstError = input;
                    }
                }
            });

            // 签字板 + 协议签署校验
            var sigInputs = currentEl.querySelectorAll('[data-required="1"]');
            sigInputs.forEach(function (input) {
                if (!input.value || input.value === '') {
                    valid = false;
                    var canvas = currentEl.querySelector('.signature-canvas');
                    if (canvas) {
                        canvas.style.borderColor = '#e53935';
                        canvas.style.boxShadow = '0 0 0 2px rgba(229,57,53,0.2)';
                        setTimeout(function () {
                            canvas.style.borderColor = '';
                            canvas.style.boxShadow = '';
                        }, 3000);
                    }
                    if (!firstError) firstError = input;
                }
            });

            // 协议签署：同时校验协议勾选
            var agreementChecks = currentEl.querySelectorAll('.agreement-check input[type="checkbox"][required]');
            agreementChecks.forEach(function (cb) {
                if (!cb.checked) {
                    valid = false;
                    var block = cb.closest('.agreement-sign-block');
                    if (block) {
                        block.style.borderColor = '#e53935';
                        block.style.boxShadow = '0 0 0 2px rgba(229,57,53,0.15)';
                        setTimeout(function () {
                            block.style.borderColor = '';
                            block.style.boxShadow = '';
                        }, 3000);
                    }
                    cb.style.outline = '2px solid #e53935';
                    if (!firstError) firstError = cb;
                }
            });

            if (!valid) {
                if (firstError) firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                showToast('请完成当前步骤的所有必填项');
                setTimeout(function () {
                    currentEl.querySelectorAll('.radio-group').forEach(function (g) {
                        g.style.outline = '';
                    });
                    currentEl.querySelectorAll('input, textarea, select').forEach(function (el) {
                        el.style.borderColor = '';
                        el.style.outline = '';
                    });
                }, 2500);
            }

            return valid;
        }

        function goToStep(target) {
            var steps = document.querySelectorAll('.form-step');
            if (steps.length === 0) return;
            if (target < 0 || target >= steps.length) return;

            // 先评估逻辑条件（在新步骤显示前，确保逻辑组状态正确）
            if (typeof window.evaluateLogicConditions === 'function') {
                window.evaluateLogicConditions();
            }

            // 显示目标，隐藏其他
            steps.forEach(function (s, i) {
                if (i === target) {
                    s.style.display = '';
                    s.style.animation = 'fadeSlideIn 0.35s ease';
                } else {
                    s.style.display = 'none';
                }
            });

            currentStep = target;
            totalSteps = steps.length;

            // 更新步骤指示器
            stepItems.forEach(function (item, i) {
                item.classList.remove('active', 'completed');
                if (i < target) item.classList.add('completed');
                if (i === target) item.classList.add('active');
            });

            // 更新步骤进度文字
            var progressText = document.getElementById('stepProgressText');
            if (progressText) {
                progressText.innerHTML = '步骤 <strong>' + (target + 1) + '</strong> / ' + totalSteps;
            }

            // 滚动到目标步骤 + 延迟再次评估（确保 display 已生效后重新检查逻辑）
            setTimeout(function () {
                var targetStep = document.querySelector('.form-step[data-step="' + target + '"]');
                if (targetStep) {
                    targetStep.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                if (typeof window.evaluateLogicConditions === 'function') {
                    window.evaluateLogicConditions();
                }
            }, 200);

            // 如果到最后一页，聚焦提交按钮
            if (target === totalSteps - 1) {
                var submitBtn = document.getElementById('submitSurveyBtn');
                if (submitBtn) setTimeout(function () { submitBtn.focus(); }, 500);
            }
        }

        // 暴露到全局
        window.goToStep = goToStep;
    }

    // ==============================
    // Toast 提示
    // ==============================
    var toast = document.getElementById('toast');
    if (toast) {
        window.showToast = function (msg, duration) {
            duration = duration || 2500;
            toast.textContent = msg;
            toast.classList.add('show');
            clearTimeout(toast._timer);
            toast._timer = setTimeout(function () {
                toast.classList.remove('show');
            }, duration);
        };
    }

    // ==============================
    // H5 表单校验增强
    // ==============================
    if (surveyForm) {
        surveyForm.addEventListener('submit', function (e) {
            var valid = true;
            var firstError = null;

            // 校验 required 输入框
            var requiredInputs = surveyForm.querySelectorAll('input[required], textarea[required], select[required]');
            requiredInputs.forEach(function (input) {
                input.style.borderColor = '';
                if (input.type === 'radio') {
                    var name = input.name;
                    var checked = surveyForm.querySelector('input[name="' + name + '"]:checked');
                    if (!checked) {
                        valid = false;
                        var group = surveyForm.querySelector('.radio-group');
                        if (group) group.style.outline = '2px solid #e53935';
                        if (!firstError) firstError = input;
                    }
                } else if (input.type === 'checkbox' && input.closest('.agreement-check')) {
                    if (!input.checked) {
                        valid = false;
                        input.style.outline = '2px solid #e53935';
                        if (!firstError) firstError = input;
                    }
                } else {
                    if (!input.value.trim()) {
                        valid = false;
                        input.style.borderColor = '#e53935';
                        if (!firstError) firstError = input;
                    }
                }
            });

            // 校验签字板
            var sigDataInputs = surveyForm.querySelectorAll('[data-required="1"]');
            sigDataInputs.forEach(function (input) {
                if (!input.value || input.value === '') {
                    valid = false;
                    var canvas = input.parentElement.querySelector('.signature-canvas');
                    if (canvas) {
                        canvas.style.borderColor = '#e53935';
                        canvas.style.boxShadow = '0 0 0 2px rgba(229,57,53,0.2)';
                        setTimeout(function () {
                            canvas.style.borderColor = '';
                            canvas.style.boxShadow = '';
                        }, 3000);
                    }
                    if (!firstError) firstError = input;
                }
            });

            if (!valid) {
                e.preventDefault();
                if (firstError) firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                showToast('请填写所有必填项并完成签名');
                setTimeout(function () {
                    var groups = surveyForm.querySelectorAll('.radio-group');
                    groups.forEach(function (g) { g.style.outline = ''; });
                }, 2000);
            }
        });
    }

    // ==============================
    // 下拉菜单
    // ==============================
    var dropdownToggles = document.querySelectorAll('.dropdown-toggle');
    dropdownToggles.forEach(function (toggle) {
        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var menu = this.nextElementSibling;
            if (menu && menu.classList.contains('dropdown-menu')) {
                var wasOpen = menu.classList.contains('show');
                document.querySelectorAll('.dropdown-menu.show').forEach(function (m) {
                    m.classList.remove('show');
                });
                menu.classList.toggle('show', !wasOpen);
            }
        });
    });

    document.addEventListener('click', function () {
        document.querySelectorAll('.dropdown-menu.show').forEach(function (m) {
            m.classList.remove('show');
        });
    });

    // ==============================
    // 文件上传校验 + 图片预览（含相机拍照）
    // ==============================
    var fileInputs = document.querySelectorAll('.form-file');
    fileInputs.forEach(function (input) {
        var isImageInput = input.getAttribute('data-is-image') === '1';

        input.addEventListener('change', function () {
            var files = this.files;
            var maxSize = parseFloat(this.getAttribute('data-max-size')) || 5;
            var maxCount = parseInt(this.getAttribute('data-max-count')) || 1;
            var allowedExts = (this.getAttribute('data-extensions') || '').toLowerCase().split(',').map(function (e) { return e.trim(); }).filter(Boolean);
            var maxBytes = maxSize * 1024 * 1024;
            var errors = [];
            var validFiles = [];

            // 检查数量
            if (files.length > maxCount) {
                errors.push('最多只能上传 ' + maxCount + ' 个文件，当前选择了 ' + files.length + ' 个');
            }

            // 检查每个文件
            for (var i = 0; i < files.length; i++) {
                var file = files[i];
                var ext = file.name.split('.').pop().toLowerCase();

                if (file.size > maxBytes) {
                    errors.push('文件 "' + file.name + '" 大小 ' + (file.size / 1024 / 1024).toFixed(1) + ' MB，超过上限 ' + maxSize + ' MB');
                } else if (allowedExts.length > 0 && allowedExts.indexOf(ext) === -1) {
                    errors.push('文件 "' + file.name + '" 类型不支持，允许：' + allowedExts.join(', '));
                } else {
                    validFiles.push(file);
                }
            }

            // 显示/清除错误
            var errorEl = this.parentNode.querySelector('.file-error');
            if (errorEl) errorEl.remove();

            if (errors.length > 0) {
                this.value = ''; // 清空
                var errDiv = document.createElement('div');
                errDiv.className = 'file-error';
                errDiv.textContent = errors.join('；');
                errDiv.style.cssText = 'color:#e53935;font-size:12px;margin-top:6px;line-height:1.6;';
                this.parentNode.appendChild(errDiv);
                if (typeof showToast !== 'undefined') showToast(errors[0]);
                // 清空预览
                clearImagePreview(this);
            } else {
                // 预览文件名
                var names = [];
                for (var k = 0; k < files.length && k < maxCount; k++) {
                    names.push(files[k].name);
                }
                var label = this.parentNode.querySelector('.file-name-preview');
                if (!label) {
                    label = document.createElement('span');
                    label.className = 'file-name-preview';
                    label.style.cssText = 'display:block;margin-top:6px;font-size:12px;color:#1a73e8;word-break:break-all;';
                    this.parentNode.appendChild(label);
                }
                label.textContent = names.join(', ');

                // 图片预览（相机拍照后立即可见）
                if (isImageInput) {
                    showImagePreview(this, validFiles);
                }
            }
        });

        // 图片预览函数
        function showImagePreview(fileInput, validFiles) {
            var previewContainer = document.getElementById(fileInput.id + '_preview');
            if (!previewContainer) return;
            previewContainer.innerHTML = '';
            previewContainer.style.display = '';

            var shown = Math.min(validFiles.length, maxCount || 4);
            for (var p = 0; p < shown; p++) {
                (function (file) {
                    var reader = new FileReader();
                    reader.onload = function (e) {
                        var wrap = document.createElement('div');
                        wrap.style.cssText = 'display:inline-block;margin:4px;position:relative;';
                        var img = document.createElement('img');
                        img.src = e.target.result;
                        img.style.cssText = 'width:100px;height:100px;object-fit:cover;border-radius:6px;border:1px solid #e0e0e0;';
                        img.alt = file.name;
                        wrap.appendChild(img);
                        var nameTag = document.createElement('div');
                        nameTag.textContent = file.name.length > 12 ? file.name.substring(0, 12) + '...' : file.name;
                        nameTag.style.cssText = 'font-size:10px;color:#666;text-align:center;margin-top:2px;';
                        wrap.appendChild(nameTag);
                        previewContainer.appendChild(wrap);
                    };
                    reader.readAsDataURL(file);
                })(validFiles[p]);
            }
        }

        function clearImagePreview(fileInput) {
            var previewContainer = document.getElementById(fileInput.id + '_preview');
            if (previewContainer) {
                previewContainer.innerHTML = '';
                previewContainer.style.display = 'none';
            }
        }

        // 表单提交前做最终校验
        if (surveyForm) {
            surveyForm.addEventListener('submit', function () {
                var errorEl = input.parentNode.querySelector('.file-error');
                if (errorEl) {
                    var hint = input.parentNode.querySelector('.file-upload-hint');
                    if (hint) hint.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        }
    });

    // ==============================
    // 编辑模式 - 已有文件删除按钮
    // ==============================
    var existingFileDeleteBtns = document.querySelectorAll('.existing-file-delete-btn');
    existingFileDeleteBtns.forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            var item = this.closest('.existing-file-item');
            var fieldName = this.getAttribute('data-field');
            var attId = this.getAttribute('data-attachment-id');
            if (!item || !fieldName) return;

            // 标记为已删除
            item.classList.add('deleted');
            this.disabled = true;
            this.textContent = '✓';

            // 更新隐藏的删除ID列表
            var deletedInput = document.querySelector('input[name="' + fieldName + '_deleted_ids"]');
            if (deletedInput) {
                var ids = deletedInput.value ? deletedInput.value.split(',') : [];
                if (ids.indexOf(attId) === -1) ids.push(attId);
                deletedInput.value = ids.join(',');
            }
        });
    });

    // ==============================
    // 条件显示逻辑（任意题型通用属性）
    // ==============================
    function evaluateLogicConditions() {
        var groups = document.querySelectorAll('.logic-group');
        if (groups.length === 0) return;

        groups.forEach(function (group) {
            var dependsOn = group.getAttribute('data-logic-depends');
            var dependsValue = group.getAttribute('data-logic-value');
            var dependsOp = group.getAttribute('data-logic-op') || 'equals';
            if (!dependsOn || dependsValue === null || dependsValue === undefined) return;

            // 查找依赖的题目（兼容 checkbox 的 [] 后缀、radio 组、select 等）
            var sourceInputs = document.querySelectorAll('[name="' + dependsOn + '"], [name="' + dependsOn + '[]"]');
            var matched = false;

            // 处理 radio/checkbox 组：检测哪一项被选中
            if (sourceInputs.length > 0 && (sourceInputs[0].type === 'radio' || sourceInputs[0].type === 'checkbox')) {
                // radio 单选 / checkbox 多选：取 checked 的 value
                sourceInputs.forEach(function (input) {
                    if (input.checked) {
                        var cmpVal = input.value;
                        if (dependsOp === 'equals' && cmpVal === dependsValue) matched = true;
                        else if (dependsOp === 'not_equals' && cmpVal !== dependsValue) matched = true;
                        else if (dependsOp === 'contains' && cmpVal.indexOf(dependsValue) >= 0) matched = true;
                    }
                });
            } else if (sourceInputs.length > 0) {
                // select / textarea / text / number 等
                var val = sourceInputs[0].value;
                if (dependsOp === 'equals' && val === dependsValue) matched = true;
                else if (dependsOp === 'not_equals' && val !== dependsValue) matched = true;
                else if (dependsOp === 'contains' && val.indexOf(dependsValue) >= 0) matched = true;
            }

            // 显示/隐藏
            if (matched) {
                group.style.display = '';
                var hiddenInputs = group.querySelectorAll('[data-logic-hidden]');
                hiddenInputs.forEach(function (el) {
                    el.setAttribute('required', '');
                    el.removeAttribute('data-logic-hidden');
                });
            } else {
                group.style.display = 'none';
                var reqInputs = group.querySelectorAll('input[required], textarea[required], select[required]');
                reqInputs.forEach(function (el) {
                    el.removeAttribute('required');
                    el.setAttribute('data-logic-hidden', '1');
                });
                // 清除已选值
                var radios = group.querySelectorAll('input[type="radio"]:checked');
                radios.forEach(function (r) { r.checked = false; });
                var checks = group.querySelectorAll('input[type="checkbox"]:checked');
                checks.forEach(function (c) { c.checked = false; });
            }
        });
    }

    // 暴露到全局
    window.evaluateLogicConditions = evaluateLogicConditions;

    // 使用事件委托监听表单内所有输入变化
    if (surveyForm) {
        surveyForm.addEventListener('change', function (e) {
            var target = e.target;
            if (target && (target.tagName === 'INPUT' || target.tagName === 'SELECT' || target.tagName === 'TEXTAREA')) {
                evaluateLogicConditions();
            }
        });
        surveyForm.addEventListener('input', function (e) {
            var target = e.target;
            if (target && (target.tagName === 'TEXTAREA' || target.type === 'text' || target.type === 'number')) {
                evaluateLogicConditions();
            }
        });
    }

    // 页面加载时首次评估
    evaluateLogicConditions();

    // 提交前确保隐藏的逻辑题不会触发浏览器校验
    if (surveyForm) {
        surveyForm.addEventListener('submit', function () {
            var groups = document.querySelectorAll('.logic-group');
            groups.forEach(function (group) {
                if (group.style.display === 'none') {
                    var hiddenReq = group.querySelectorAll('[data-logic-hidden]');
                    hiddenReq.forEach(function (el) { el.removeAttribute('required'); el.setAttribute('data-logic-hidden', '1'); });
                    var radios = group.querySelectorAll('input[type="radio"]:checked');
                    radios.forEach(function (r) { r.checked = false; });
                    var checks = group.querySelectorAll('input[type="checkbox"]:checked');
                    checks.forEach(function (c) { c.checked = false; });
                }
            });
        });
    }

    // ==============================
    // 手写签字板 + 图片预览（支持协议签署 agreement_sign）
    // ==============================
    var sigCanvases = document.querySelectorAll('.signature-canvas');
    sigCanvases.forEach(function (canvas) {
        var sigId = canvas.getAttribute('data-sig');
        var ctx = canvas.getContext('2d');
        var drawing = false;
        var hasDrawn = false;
        var lastX = 0, lastY = 0;
        var hiddenInput = document.getElementById(sigId + '_data');
        var previewWrap = document.getElementById(sigId + '_preview');
        var previewImg = document.getElementById(sigId + '_preview_img');
        var canvasWrap = document.getElementById(sigId + '_canvas_wrap');

        // 设置 canvas 实际分辨率（避免模糊）
        function resizeCanvas() {
            var rect = canvas.getBoundingClientRect();
            var dpr = window.devicePixelRatio || 1;
            var w = rect.width * dpr;
            var h = rect.height * dpr;
            if (canvas.width !== w || canvas.height !== h) {
                canvas.width = w;
                canvas.height = h;
                ctx.scale(dpr, dpr);
                // 重绘已有内容
                if (hiddenInput && hiddenInput.value) {
                    var img = new Image();
                    img.onload = function () {
                        ctx.drawImage(img, 0, 0, canvas.getBoundingClientRect().width, canvas.getBoundingClientRect().height);
                    };
                    img.src = hiddenInput.value;
                }
            }
        }
        resizeCanvas();

        function getPos(e) {
            var rect = canvas.getBoundingClientRect();
            var clientX, clientY;
            if (e.touches && e.touches.length > 0) {
                clientX = e.touches[0].clientX;
                clientY = e.touches[0].clientY;
            } else if (e.changedTouches && e.changedTouches.length > 0) {
                clientX = e.changedTouches[0].clientX;
                clientY = e.changedTouches[0].clientY;
            } else {
                clientX = e.clientX;
                clientY = e.clientY;
            }
            return {
                x: clientX - rect.left,
                y: clientY - rect.top
            };
        }

        function startDraw(e) {
            e.preventDefault();
            drawing = true;
            hasDrawn = true;
            var pos = getPos(e);
            lastX = pos.x;
            lastY = pos.y;
            ctx.beginPath();
            ctx.moveTo(lastX, lastY);
        }

        function draw(e) {
            if (!drawing) return;
            e.preventDefault();
            var pos = getPos(e);
            ctx.lineWidth = 2.5;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#000';
            ctx.lineTo(pos.x, pos.y);
            ctx.stroke();
            ctx.beginPath();
            ctx.moveTo(pos.x, pos.y);
            lastX = pos.x;
            lastY = pos.y;
        }

        function endDraw(e) {
            if (!drawing) return;
            e.preventDefault();
            drawing = false;
            ctx.beginPath();
            // 更新隐藏字段
            if (hiddenInput) {
                hiddenInput.value = canvas.toDataURL('image/png');
            }
        }

        // 签到完成后显示预览图（抬笔后延迟）
        function showPreview() {
            if (!hasDrawn || !hiddenInput || !hiddenInput.value) return;
            if (previewImg && hiddenInput.value) {
                previewImg.src = hiddenInput.value;
            }
            if (canvasWrap) canvasWrap.style.display = 'none';
            if (previewWrap) previewWrap.style.display = '';
        }

        // Mouse events
        canvas.addEventListener('mousedown', startDraw);
        canvas.addEventListener('mousemove', draw);
        canvas.addEventListener('mouseup', endDraw);
        canvas.addEventListener('mouseleave', endDraw);

        // Touch events
        canvas.addEventListener('touchstart', startDraw, { passive: false });
        canvas.addEventListener('touchmove', draw, { passive: false });
        canvas.addEventListener('touchend', endDraw);
        canvas.addEventListener('touchcancel', endDraw);

        // 保存绘制数据到隐藏字段（不再自动预览，等提交时再生成图片）
        function saveSigToInput() {
            if (hasDrawn && hiddenInput) {
                hiddenInput.value = canvas.toDataURL('image/png');
            }
        }

        // 显示签名预览（提交确认时调用）
        function showSigPreview() {
            if (!hasDrawn || !hiddenInput || !hiddenInput.value) return;
            if (previewImg && hiddenInput.value) {
                previewImg.src = hiddenInput.value;
            }
            if (canvasWrap) canvasWrap.style.display = 'none';
            if (previewWrap) previewWrap.style.display = '';
        }

        // 暴露给全局提交流程
        canvas.sigSave = saveSigToInput;
        canvas.sigShowPreview = showSigPreview;
        canvas.sigHasDrawn = function () { return hasDrawn || canvas.getAttribute('data-has-existing-sig') === '1'; };
        canvas.sigGetHiddenInput = function () { return hiddenInput; };

        // 确认签字按钮
        var confirmBtn = document.querySelector('.sig-confirm-btn[data-sig="' + sigId + '"]');
        if (confirmBtn) {
            confirmBtn.addEventListener('click', function () {
                if (!hasDrawn) {
                    if (typeof showToast !== 'undefined') showToast('请先在签名区域手写签名');
                    return;
                }
                // 保存签名数据
                saveSigToInput();
                // 显示预览
                showSigPreview();
                // 更新确认按钮状态
                confirmBtn.textContent = '✓ 已确认';
                confirmBtn.style.background = 'linear-gradient(135deg, #34a853, #1e8e3e)';
                confirmBtn.style.boxShadow = '0 2px 8px rgba(52,168,83,0.3)';
                confirmBtn.disabled = true;
                if (typeof showToast !== 'undefined') showToast('签名已确认 ✓', 1500);
            });
        }

        // 清除按钮
        var clearBtn = document.querySelector('.sig-clear-btn[data-sig="' + sigId + '"]');
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                ctx.setTransform(1, 0, 0, 1, 0, 0); // 重置变换矩阵
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                var dpr = window.devicePixelRatio || 1;
                ctx.scale(dpr, dpr);
                ctx.beginPath();
                hasDrawn = false;
                if (hiddenInput) hiddenInput.value = '';
                if (previewWrap) previewWrap.style.display = 'none';
                if (canvasWrap) canvasWrap.style.display = '';
                // 恢复确认按钮
                if (confirmBtn) {
                    confirmBtn.textContent = '确认签字';
                    confirmBtn.style.background = 'linear-gradient(135deg, #1a73e8, #1557b0)';
                    confirmBtn.style.boxShadow = '0 2px 8px rgba(26,115,232,0.25)';
                    confirmBtn.disabled = false;
                }
            });
        }

        // 重新签名按钮
        var reSignBtn = document.querySelector('.sig-re-sign-btn[data-sig="' + sigId + '"]');
        if (reSignBtn) {
            reSignBtn.addEventListener('click', function () {
                ctx.setTransform(1, 0, 0, 1, 0, 0); // 重置变换矩阵
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                var dpr = window.devicePixelRatio || 1;
                ctx.scale(dpr, dpr);
                ctx.beginPath();
                hasDrawn = false;
                if (hiddenInput) hiddenInput.value = '';
                if (previewWrap) previewWrap.style.display = 'none';
                if (canvasWrap) canvasWrap.style.display = '';
                // 恢复确认按钮
                if (confirmBtn) {
                    confirmBtn.textContent = '确认签字';
                    confirmBtn.style.background = 'linear-gradient(135deg, #1a73e8, #1557b0)';
                    confirmBtn.style.boxShadow = '0 2px 8px rgba(26,115,232,0.25)';
                    confirmBtn.disabled = false;
                }
            });
        }

        // 表单提交前：将 canvas 转图片数据写入隐藏字段（不再自动显示预览）
        if (surveyForm) {
            surveyForm.addEventListener('submit', function () {
                saveSigToInput();
            });
        }
    });

    // ==============================
    // 签名提交确认：点击提交 → 生成签名图片展示预览 → 确认后再提交
    // ==============================
    (function () {
        var surveyForm = document.getElementById('surveyForm');
        var submitBtn = document.getElementById('submitSurveyBtn');
        if (!surveyForm || !submitBtn) return;

        // 标记是否已生成过签名预览（二次点击确认）
        var sigPreviewGenerated = false;

        // 在 submit 事件中处理签名生成
        surveyForm.addEventListener('submit', function (e) {
            var sigCanvases = document.querySelectorAll('.signature-canvas');
            if (sigCanvases.length === 0) return; // 无签名区，正常提交

            // 如果已生成预览，这是第二次点击（确认提交），放行
            if (sigPreviewGenerated) {
                sigPreviewGenerated = false;
                // 恢复按钮文字
                var origText = submitBtn.getAttribute('data-orig-text');
                if (origText) submitBtn.textContent = origText;
                submitBtn.style.background = '';
                submitBtn.style.boxShadow = '';
                return;
            }

            // 首次点击：生成所有签名图片并展示预览
            sigCanvases.forEach(function (canvas) {
                if (canvas.sigSave) canvas.sigSave();
            });

            // 检查是否所有签名都已绘制
            var hasAllSigs = true;
            sigCanvases.forEach(function (canvas) {
                if (canvas.sigHasDrawn && !canvas.sigHasDrawn()) hasAllSigs = false;
            });
            if (!hasAllSigs) {
                if (typeof showToast !== 'undefined') showToast('请完成所有签名');
                return; // 让已有校验拦截
            }

            // 阻止提交，先展示预览
            e.preventDefault();

            // 展示所有签名预览
            sigCanvases.forEach(function (canvas) {
                if (canvas.sigShowPreview) canvas.sigShowPreview();
            });

            sigPreviewGenerated = true;

            // 提示用户确认
            if (typeof showToast !== 'undefined') showToast('签名预览已生成，请确认无误后再次点击提交 ✅', 3000);

            // 更改提交按钮
            submitBtn.setAttribute('data-orig-text', submitBtn.textContent);
            submitBtn.textContent = '✓ 确认提交';
            submitBtn.style.background = 'linear-gradient(135deg, #34a853, #1e8e3e)';
            submitBtn.style.boxShadow = '0 4px 16px rgba(52,168,83,0.4)';
            submitBtn.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    })();

    // ==============================
    // 暂存草稿 — 防误触退出
    // ==============================
    (function () {
        var surveyForm = document.getElementById('surveyForm');
        if (!surveyForm) return;

        var questionnaireId = surveyForm.getAttribute('data-questionnaire-id') || '0';
        var draftIdInput = document.getElementById('draftIdInput');
        var saveDraftBtn = document.getElementById('saveDraftBtn');
        var submitBtn = document.getElementById('submitSurveyBtn');

        // localStorage key
        function getStorageKey() {
            var assignmentId = '';
            var ai = document.querySelector('input[name="assignment_id"]');
            if (ai) assignmentId = '_' + ai.value;
            return 'survey_draft_' + questionnaireId + assignmentId;
        }

        // 收集表单所有数据
        function collectFormData() {
            var data = {};
            var inputs = surveyForm.querySelectorAll('input, textarea, select');
            inputs.forEach(function (input) {
                if (!input.name) return;
                if (input.type === 'file') return; // 不暂存文件
                if (input.type === 'radio') {
                    if (input.checked) data[input.name] = input.value;
                    return;
                }
                if (input.type === 'checkbox') {
                    if (!data[input.name]) data[input.name] = [];
                    if (input.checked) data[input.name].push(input.value);
                    return;
                }
                data[input.name] = input.value;
            });
            // 收集签名 canvas 数据
            var sigInputs = surveyForm.querySelectorAll('input[data-required="1"]');
            sigInputs.forEach(function (si) {
                if (si.value) data[si.name] = si.value;
            });
            return data;
        }

        // 恢复表单数据
        function restoreFormData(data) {
            if (!data || typeof data !== 'object') return;
            Object.keys(data).forEach(function (name) {
                var value = data[name];
                var el = surveyForm.querySelector('[name="' + CSS.escape(name) + '"]');
                if (!el) {
                    // 可能是一组 radio/checkbox
                    var radios = surveyForm.querySelectorAll('input[name="' + CSS.escape(name) + '"]');
                    if (radios.length > 0) {
                        if (Array.isArray(value)) {
                            radios.forEach(function (r) {
                                if (value.indexOf(r.value) >= 0) r.checked = true;
                            });
                        } else {
                            radios.forEach(function (r) {
                                if (r.value === value) r.checked = true;
                            });
                        }
                    }
                    return;
                }
                if (el.type === 'checkbox' || el.type === 'radio') {
                    if (el.value === value || (Array.isArray(value) && value.indexOf(el.value) >= 0)) {
                        el.checked = true;
                    }
                } else if (el.type !== 'file') {
                    el.value = value;
                }
            });
            // 恢复签名
            var sigDataInputs = surveyForm.querySelectorAll('input[data-required="1"]');
            sigDataInputs.forEach(function (si) {
                if (data[si.name] && si.name.indexOf('_sigdata') >= 0) {
                    var sigId = si.id.replace('_data', '');
                    var canvas = document.getElementById(sigId + '_canvas');
                    var previewImg = document.getElementById(sigId + '_preview_img');
                    var previewWrap = document.getElementById(sigId + '_preview');
                    var canvasWrap = document.getElementById(sigId + '_canvas_wrap');
                    if (previewImg && data[si.name]) {
                        previewImg.src = data[si.name];
                        si.value = data[si.name];
                        if (canvasWrap) canvasWrap.style.display = 'none';
                        if (previewWrap) previewWrap.style.display = '';
                    }
                }
            });
        }

        // 保存到 localStorage（节流 2 秒）
        var saveTimer = null;
        function autoSave() {
            clearTimeout(saveTimer);
            saveTimer = setTimeout(function () {
                var data = collectFormData();
                var key = getStorageKey();
                try {
                    localStorage.setItem(key, JSON.stringify(data));
                } catch (e) { /* quota exceeded, ignore */ }
            }, 2000);
        }

        // 恢复草稿
        function restoreDraft() {
            var key = getStorageKey();
            var saved = localStorage.getItem(key);
            if (saved) {
                try {
                    var data = JSON.parse(saved);
                    // 只有当有实质内容时才恢复
                    var hasContent = false;
                    Object.keys(data).forEach(function (k) {
                        var v = data[k];
                        if (v && (!Array.isArray(v) || v.length > 0)) hasContent = true;
                    });
                    if (hasContent) {
                        restoreFormData(data);
                        if (typeof showToast !== 'undefined') showToast('已恢复上次未完成的填写', 2500);
                    }
                } catch (e) { /* ignore */ }
            }
        }

        // 清除草稿
        function clearDraft() {
            try {
                localStorage.removeItem(getStorageKey());
            } catch (e) { /* ignore */ }
        }

        // 监听所有输入变化以触发自动保存
        surveyForm.addEventListener('input', autoSave);
        surveyForm.addEventListener('change', autoSave);

        // 页面加载时恢复
        restoreDraft();
        // 恢复草稿后重新评估逻辑条件
        if (typeof evaluateLogicConditions === 'function') {
            evaluateLogicConditions();
        }

        // 提交成功后清除草稿
        if (submitBtn) {
            submitBtn.addEventListener('click', function () {
                // 延迟清除，确保表单已提交
                setTimeout(clearDraft, 100);
            });
        }

        // "暂存草稿"按钮 — 保存到服务器
        if (saveDraftBtn) {
            saveDraftBtn.addEventListener('click', function () {
                var formData = new FormData(surveyForm);
                formData.append('action', 'save_draft');
                // 同时也更新 localStorage
                var localData = collectFormData();
                try {
                    localStorage.setItem(getStorageKey(), JSON.stringify(localData));
                } catch (e) { /* ignore */ }

                // 禁用按钮防重复点击
                saveDraftBtn.disabled = true;
                saveDraftBtn.textContent = '⏳ 保存中...';

                fetch('save_draft.php', {
                    method: 'POST',
                    body: formData
                })
                .then(function (resp) { return resp.json(); })
                .then(function (result) {
                    saveDraftBtn.disabled = false;
                    saveDraftBtn.textContent = '💾 暂存草稿';
                    if (result.success) {
                        // 更新 draft_id
                        if (result.response_id && draftIdInput) {
                            draftIdInput.value = result.response_id;
                        }
                        if (typeof showToast !== 'undefined') showToast('草稿已保存到服务器 ✅');
                    } else {
                        if (typeof showToast !== 'undefined') showToast('暂存失败：' + (result.message || '未知错误'));
                    }
                })
                .catch(function () {
                    saveDraftBtn.disabled = false;
                    saveDraftBtn.textContent = '💾 暂存草稿';
                    if (typeof showToast !== 'undefined') showToast('网络异常，草稿已保存到本地');
                });
            });
        }
    })();

});
