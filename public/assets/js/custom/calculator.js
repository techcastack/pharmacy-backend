// calculator.js - Interactive Calculator logic with zero dependencies
$(document).ready(function () {
    const $display = $('#display');
    let lastAnswer = '0';

    // Focus display when modal opens
    $('#calculatorModal').on('shown.bs.modal', function() {
        if ($display.length) {
            $display.focus();
        }
    });

    // Listen to button clicks on the calculator modal
    $('#calculatorModal button').on('click', function (e) {
        e.preventDefault();
        const $btn = $(this);
        const id = $btn.attr('id');
        const text = $btn.text().trim();

        if (!id) return;
        if (!$display.length) return;

        let val = $display.val();

        // Specific Button Actions
        if (id === 'clear') {
            $display.val('');
        } else if (id === 'backspace') {
            $display.val(val.slice(0, -1));
        } else if (id === 'equal') {
            if (val) {
                let res = evaluate(val);
                $display.val(res);
                lastAnswer = res;
            }
        } else if (id === 'ans') {
            $display.val(val + lastAnswer);
        } else if (id === 'square-root') {
            $display.val(val + '√(');
        } else if (id === 'square') {
            $display.val(val + '^2');
        } else if (id === 'left-parenthesis') {
            $display.val(val + '(');
        } else if (id === 'right-parenthesis') {
            $display.val(val + ')');
        } else if (id === 'divide') {
            $display.val(val + '÷');
        } else if (id === 'multiply') {
            $display.val(val + '×');
        } else if (id === 'subtract') {
            $display.val(val + '−');
        } else if (id === 'add') {
            $display.val(val + '+');
        } else if (id === 'percentage') {
            $display.val(val + '%');
        } else {
            // Numbers, dot, etc.
            $display.val(val + text);
        }
    });

    // Safe mathematical parser and evaluator
    function evaluate(expr) {
        let sanitized = expr
            .replace(/×/g, '*')
            .replace(/÷/g, '/')
            .replace(/−/g, '-')
            .replace(/%/g, '/100');

        // Handle square root expressions: e.g. √(...) -> Math.sqrt(...)
        let rootRegex = /√\(([^)]+)\)/g;
        while (rootRegex.test(sanitized)) {
            sanitized = sanitized.replace(rootRegex, 'Math.sqrt($1)');
        }
        // Handle standalone roots: e.g. √9 -> Math.sqrt(9)
        sanitized = sanitized.replace(/√([0-9.]+)/g, 'Math.sqrt($1)');

        // Handle power expressions: e.g. (expr)^2 -> Math.pow(expr, 2)
        let squareRegex = /([0-9.]+)\^2/g;
        while (squareRegex.test(sanitized)) {
            sanitized = sanitized.replace(squareRegex, 'Math.pow($1, 2)');
        }
        let parenSquareRegex = /\(([^)]+)\)\^2/g;
        while (parenSquareRegex.test(sanitized)) {
            sanitized = sanitized.replace(parenSquareRegex, 'Math.pow($1, 2)');
        }

        try {
            // Evaluate expression safely
            const result = new Function('return ' + sanitized)();
            if (result !== undefined && !isNaN(result)) {
                // Return cleaned floating point response (up to 10 decimal digits)
                return parseFloat(Number(result).toFixed(10)).toString();
            }
            return 'Error';
        } catch (err) {
            return 'Error';
        }
    }
});
