define([
    'Magento_Checkout/js/view/payment/default',
    'Magento_Checkout/js/model/full-screen-loader'
], function (Component, fullScreenLoader) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Synqt_Payment/payment/synqt',
            redirectAfterPlaceOrder: false
        },

        /**
         * Sends the payer to the SYNQT hosted payment page once the order exists.
         */
        afterPlaceOrder: function () {
            fullScreenLoader.startLoader();
            window.location.replace(window.checkoutConfig.payment.synqt.redirectUrl);
        }
    });
});
