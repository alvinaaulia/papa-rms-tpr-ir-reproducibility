(function initTaxMoneyInputs() {
    function rawValue(value) {
        const digits = String(value ?? "").replace(/\D/g, "");

        if (digits === "") {
            return "";
        }

        return digits.replace(/^0+(?=\d)/, "");
    }

    function formatValue(value) {
        const digits = rawValue(value);

        return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
    }

    function caretPositionForDigits(formattedValue, digitCount) {
        if (digitCount <= 0) {
            return 0;
        }

        let digitsSeen = 0;

        for (let index = 0; index < formattedValue.length; index += 1) {
            if (/\d/.test(formattedValue[index])) {
                digitsSeen += 1;
            }

            if (digitsSeen === digitCount) {
                return index + 1;
            }
        }

        return formattedValue.length;
    }

    function formatInput(input) {
        const previousValue = input.value;
        const previousCaret = input.selectionStart ?? previousValue.length;
        const digitsBeforeCaret = rawValue(previousValue.slice(0, previousCaret)).length;
        const formattedValue = formatValue(previousValue);

        input.value = formattedValue;

        if (document.activeElement === input && typeof input.setSelectionRange === "function") {
            const nextCaret = caretPositionForDigits(formattedValue, digitsBeforeCaret);
            input.setSelectionRange(nextCaret, nextCaret);
        }
    }

    function init(root = document) {
        root.querySelectorAll(".js-money-input").forEach((input) => {
            if (input.dataset.moneyInputReady === "true") {
                return;
            }

            input.dataset.moneyInputReady = "true";
            input.addEventListener("input", () => formatInput(input));
            input.addEventListener("blur", () => formatInput(input));
            formatInput(input);
        });
    }

    window.TaxMoneyInput = {
        formatValue,
        init,
        rawValue,
    };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => init());
    } else {
        init();
    }
})();
