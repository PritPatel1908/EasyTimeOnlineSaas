(function () {
    "use strict";

    function normalize(value) {
        return String(value || '').trim().toLowerCase().replace(/\s+/g, ' ');
    }

    function aliasesFor(select) {
        var aliases = [];

        Array.prototype.forEach.call(select.options, function (option) {
            if (option.disabled || (option.parentElement && option.parentElement.disabled)) {
                return;
            }

            var label = option.textContent || '';
            var codePrefix = label.match(/^\s*([a-z0-9._/-]+)\s+[-\u2013\u2014]\s+/i);
            var parenthesizedCode = label.match(/\(([a-z0-9._/-]+)\)\s*$/i);
            var parenthesizedSuffix = label.match(/^(.*?)\s+\([^()]*\)\s*$/);
            var values = [label, option.dataset.code];

            if (!/^\d+$/.test(option.value)) {
                values.push(option.value);
            }

            if (codePrefix) {
                values.push(codePrefix[1]);
            }
            if (parenthesizedCode) {
                values.push(parenthesizedCode[1]);
            }
            if (parenthesizedSuffix) {
                values.push(parenthesizedSuffix[1]);
            }

            values.forEach(function (value) {
                var normalized = normalize(value);
                if (normalized) {
                    aliases.push({
                        value: option.value,
                        words: normalized.split(' ')
                    });
                }
            });
        });

        aliases.sort(function (left, right) {
            return right.words.length - left.words.length;
        });

        return aliases;
    }

    function matchValues(text, aliases) {
        var values = [];
        var segments = text.split(/[\t\r\n,;]+/);

        segments.forEach(function (segment) {
            var normalized = normalize(segment);
            if (!normalized) {
                return;
            }

            var exactMatch = aliases.find(function (alias) {
                return alias.words.join(' ') === normalized;
            });

            if (exactMatch) {
                values.push(exactMatch.value);
                return;
            }

            var words = normalized.split(' ');
            var index = 0;

            while (index < words.length) {
                var match = aliases.find(function (alias) {
                    if (index + alias.words.length > words.length) {
                        return false;
                    }

                    for (var wordIndex = 0; wordIndex < alias.words.length; wordIndex++) {
                        if (alias.words[wordIndex] !== words[index + wordIndex]) {
                            return false;
                        }
                    }

                    return true;
                });

                if (match) {
                    values.push(match.value);
                    index += match.words.length;
                } else {
                    index++;
                }
            }
        });

        return values;
    }

    document.addEventListener('paste', function (event) {
        var select = event.target.matches && event.target.matches('select[multiple]')
            ? event.target
            : Array.prototype.find.call(document.querySelectorAll('select[multiple]'), function (candidate) {
                return candidate.tomselect
                    && candidate.tomselect.control_input === event.target;
            });

        if (!select) {
            return;
        }

        var clipboard = event.clipboardData;
        var text = clipboard ? clipboard.getData('text/plain') : '';
        var matchingValues = matchValues(text, aliasesFor(select));

        if (matchingValues.length === 0) {
            return;
        }

        event.preventDefault();
        var selectedValues;
        if (select.tomselect) {
            selectedValues = select.tomselect.getValue();
            if (!Array.isArray(selectedValues)) {
                selectedValues = selectedValues ? [selectedValues] : [];
            }
        } else {
            selectedValues = Array.prototype.filter.call(select.options, function (option) {
                return option.selected;
            }).map(function (option) {
                return option.value;
            });
        }

        var nextValues = Array.from(new Set(selectedValues.concat(matchingValues)));
        if (select.tomselect) {
            select.tomselect.setValue(nextValues);
            select.tomselect.control_input.value = '';
        } else {
            Array.prototype.forEach.call(select.options, function (option) {
                option.selected = nextValues.indexOf(option.value) !== -1;
            });
            select.dispatchEvent(new Event('change', {bubbles: true}));
        }
    });
})();
