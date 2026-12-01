/**
 * Shows the reminder notice above the checkout email field and saves a valid guest email
 * on the cart (debounced), so an abandoned cart can get a reminder.
 */
define([
    'uiComponent',
    'uiRegistry',
    'jquery',
    'mage/cookies'
], function (Component, registry, $) {
    'use strict';

    var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

    return Component.extend({
        defaults: {
            template: 'MeetMage_AbandonedCart/checkout/guest-email',
            notice: '',
            saveUrl: '',
            emailComponent: '',
            delay: 800
        },

        /** @inheritdoc */
        initialize: function () {
            var self = this,
                lastSaved = null,
                timer = null;

            this._super();

            registry.async(this.emailComponent)(function (field) {
                field.email.subscribe(function (value) {
                    clearTimeout(timer);
                    timer = setTimeout(function () {
                        value = (value || '').trim();

                        if (value === lastSaved || !EMAIL.test(value)) {
                            return;
                        }
                        lastSaved = value;
                        $.post(self.saveUrl, {
                            email: value,
                            'form_key': $.mage.cookies.get('form_key')
                        });
                    }, self.delay);
                });
            });

            return this;
        }
    });
});
