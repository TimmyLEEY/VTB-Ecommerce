document.addEventListener("DOMContentLoaded", function () {

    const printButton = document.getElementById(
        "print-invoice"
    );

    if (!printButton) {
        return;
    }

    printButton.addEventListener("click", function () {

        window.print();

    });

});