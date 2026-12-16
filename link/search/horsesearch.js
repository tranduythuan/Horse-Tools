jQuery(document).ready(function($) {
    var $ftShow = $('#ht-show');
    if (!$ftShow.length) {
        return;
    }
    var rawTypes = String($ftShow.data('types') || '');
    var rawLabels = String($ftShow.data('labels') || '');
    var postTypes = rawTypes ? rawTypes.split(',') : [];
    var postLabels = rawLabels ? rawLabels.split(',') : [];
    var rawJson = $ftShow.data('json');
    var postJson = '';
    if (rawJson) {
        try {
            postJson = atob(String(rawJson));
        } catch (e) {
            postJson = '';
        }
    }
    var postFull = parseInt($ftShow.data('full'), 10) || 10;
    var postNone = String($ftShow.data('none') || '');

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function safeUrl(url, allowHashFallback) {
        var s = String(url == null ? '' : url).replace(/[\u0000-\u001f\u007f]+/g, '').trim();
        if (!s) {
            return '';
        }
        var compact = s.replace(/[\u0000-\u0020\u007f]+/g, '');
        if (!compact) {
            return '';
        }
        if (/^(?:https?:)?\/\//i.test(compact) || /^[/?#]/.test(compact)) {
            return s;
        }
        if (/^[a-z][a-z0-9+.-]*:/i.test(compact)) {
            return allowHashFallback ? '#' : '';
        }
        return s;
    }

    function escapeRegex(str) {
        return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    var resultData = {};
    var countData = {};
    postTypes.forEach(function(type) {
        resultData[type + 'Results'] = '';
        countData[type + 'Count'] = 0;
    });

    var postLimit = postFull;
    var debounceTimer;
    var popupOpened = false;
    var cachedData = null; // Biến lưu trữ dữ liệu JSON đã fetch khi popup mở

    // Thêm các span vào #ht-staxo dựa trên postTypes và mặc định chọn tất cả
    postTypes.forEach(function(type) {
        var typeLabel = postLabels[postTypes.indexOf(type)] || type;
        $('#ht-staxo').append(`<span class="postType-filter active" data-type="${escapeHtml(type)}">${escapeHtml(typeLabel)}</span>`);
    });

    var selectedTypes = new Set(postTypes);

    $('#ht-staxo').on('click', '.postType-filter', function() {
        var selectedType = $(this).data('type');
        $(this).toggleClass('active');
        if ($(this).hasClass('active')) {
            selectedTypes.add(selectedType);
        } else {
            selectedTypes.delete(selectedType);
        }
        filterResultsBySelectedTypes();
    });

    function filterResultsBySelectedTypes() {
        var combinedResults = '';
        var hasResults = false;

        if (selectedTypes.size === 0) {
            $('#ht-show').html(`<li>${escapeHtml(postNone)}</li>`);
            return;
        }

        selectedTypes.forEach(function(type) {
            if (resultData[type + 'Results']) {
                var lbl = postLabels[postTypes.indexOf(type)] || type;
                combinedResults += `<li class="ht-stit">${escapeHtml(lbl)}</li>${resultData[type + 'Results']}`;
                hasResults = true;
            }
        });

        if (hasResults) {
            $('#ht-show').html(combinedResults);
        } else {
            $('#ht-show').html(`<li>${escapeHtml(postNone)}</li>`);
        }
    }

    function syncInputs(sourceInput) {
        var searchText = sourceInput.val();
        $('input[name="s"]').not(sourceInput).val(searchText);
    }

    $('.htopensearch').on('click', function() {
        if (!popupOpened) {
            $('#ht-sbox').modal({ fadeDuration: 200 });
            $('.jquery-modal.blocker').addClass('horse-blocker');
            popupOpened = true;

            // Khi mở popup, fetch và lưu dữ liệu vào cachedData
            if (cachedData === null && postJson) {
                fetch(postJson)
                    .then(function(response) {
                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }
                        return response.json();
                    })
                    .then(function(data) {
                        cachedData = Array.isArray(data) ? data : [];
                        var currentText = $('#ht-sinput').val() || '';
                        if (currentText.length >= 1) {
                            displayResults(cachedData, currentText);
                        }
                    })
                    .catch(function() {
                        cachedData = [];
                    });
            }

            setTimeout(function() { $('#ht-sinput').focus(); }, 500);
        }
    });

    $('input[name="s"]').on('input', function() {
        if (!popupOpened) {
            $('#ht-sbox').modal({ fadeDuration: 200 });
            $('.jquery-modal.blocker').addClass('horse-blocker');
            popupOpened = true;

            if (cachedData === null && postJson) {
                fetch(postJson)
                    .then(function(response) {
                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }
                        return response.json();
                    })
                    .then(function(data) {
                        cachedData = Array.isArray(data) ? data : [];
                        var currentText = $('input[name="s"]').first().val() || '';
                        if (currentText.length >= 1) {
                            displayResults(cachedData, currentText);
                        }
                    })
                    .catch(function() {
                        cachedData = [];
                    });
            }

            setTimeout(function() { $('#ht-sinput').focus(); }, 500);
        }

        syncInputs($(this));

        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function() {
            var searchText = $('input[name="s"]').val();
            if (searchText.length >= 1) {
                displayResults(cachedData, searchText); // Sử dụng dữ liệu từ cachedData
            } else {
                $('#ht-show').empty().removeClass('ht-showbg');
            }
        }, 100);
    });

    $('#ht-sinput').on('input', function() {
        syncInputs($(this));

        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function() {
            var searchText = $('#ht-sinput').val();
            if (searchText.length >= 1) {
                displayResults(cachedData, searchText); // Sử dụng dữ liệu từ cachedData
            } else {
                $('#ht-show').empty().removeClass('ht-showbg');
            }
        }, 100);
    });

    // Sự kiện đóng modal khi người dùng đóng popup
    $(document).on('modal:close', '#ht-sbox', function() {
        popupOpened = false;
    });

    // Xóa cache khi tải lại trang
    $(window).on('beforeunload', function() {
        cachedData = null; // Xóa cache khi người dùng tải lại trang
    });

    function removeDiacritics(str) {
        return str.normalize("NFD").replace(/[\u0300-\u036f]/g, "").replace(/đ/g, "d").replace(/Đ/g, "D");
    }

    function displayResults(data, searchText) {
        var combinedResults = '';
        var hasResults = false;

        postTypes.forEach(function(type) {
            resultData[type + 'Results'] = '';
            countData[type + 'Count'] = 0;
        });

        if (Array.isArray(data) && data.length > 0) {
            $('#ht-show').addClass('ht-showbg');

            var searchWords = String(searchText || '').trim().split(/\s+/).filter(Boolean).map(word => removeDiacritics(word.toLowerCase()));
            if (!searchWords.length) {
                $('#ht-show').empty().removeClass('ht-showbg');
                return;
            }

            data.forEach(function(item) {
                var title = String(item && item.title ? item.title : '');
                var normalizedTitle = removeDiacritics(title).toLowerCase();

                var matchFound = searchWords.every(word => normalizedTitle.includes(word));

                if (matchFound) {
                    var type = item.type;
                    if (postTypes.includes(type) && countData[type + 'Count'] < postLimit) {
                        var textHighlight = highlightSearchText(title, searchWords);
                        var url = escapeHtml(safeUrl(item.url, true) || '#');
                        var thum = safeUrl(item.thum, false);
                        var pri = escapeHtml(item.price || '');
                        var taxo = escapeHtml(item.taxonomy || '');
                        var itemHTML = thum ? 
                            `<li class="ht-ssp"><a href="${url}"><img src="${escapeHtml(thum)}" alt=""></a><a href="${url}"><span class="ht-ssap-tit">${textHighlight}</span><span class="ht-ssap-cm">${taxo}</span><span class="ht-ssap-pri">${pri}</span></a></li>` : 
                            `<li class="ht-sspno"><a href="${url}"><span class="ht-ssap-tit">${textHighlight}</span><span class="ht-ssap-cm">${taxo}</span><span class="ht-ssap-pri">${pri}</span></a></li>`;

                        resultData[type + 'Results'] += itemHTML;
                        countData[type + 'Count']++;
                        hasResults = true;
                    }
                }
            });

            filterResultsBySelectedTypes();
        }
        if (!hasResults) {
            $('#ht-show').html(`<li>${escapeHtml(postNone)}</li>`);
        }
    }

    function highlightSearchText(text, searchWords) {
        var rawText = String(text == null ? '' : text);
        var words = (searchWords || []).map(function(w) {
            return escapeRegex(String(w || '').trim());
        }).filter(Boolean);
        if (!words.length) {
            return escapeHtml(rawText);
        }
        var regex = new RegExp(words.join('|'), 'gi');
        var out = '';
        var lastIdx = 0;
        var match;
        while ((match = regex.exec(rawText)) !== null) {
            if (match.index > lastIdx) {
                out += escapeHtml(rawText.slice(lastIdx, match.index));
            }
            out += '<span class="ht-sselec">' + escapeHtml(match[0]) + '</span>';
            lastIdx = regex.lastIndex;
            if (match[0].length === 0) {
                regex.lastIndex++;
            }
        }
        if (lastIdx < rawText.length) {
            out += escapeHtml(rawText.slice(lastIdx));
        }
        return out;
    }

    $('#ht-sclose').on('click', function() {
        popupOpened = false;
    });
});
