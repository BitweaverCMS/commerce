/**
 * Apple Pay, Google Pay, PayPal and Venmo for the Braintree payment module.
 *
 * Both entry points are driven by a data attribute the module writes:
 *   [data-bt-tender]      payment page: reveal the wallets this device can use beside the card form
 *   [data-bt-wallet-pay]  draw the pay button, run the sheet, post the nonce. On a confirmation
 *                         page it stands in for the submit button with a fixed wallet and amount.
 *                         Inline (inside the tender choice, e.g. an invoice form) it follows the
 *                         chosen wallet, reads the amount from the form, and hides the page's submit.
 *
 * The sheet only authorizes. The charge is made by the server when the form is posted, for the
 * amount the server computed; this script never decides what is charged.
 */
(function() {
	'use strict';

	// What a device has to support for Google Pay to be offered at all. The real request on the
	// confirmation page comes from the gateway configuration instead.
	var GOOGLE_CARD = {
		type: 'CARD',
		parameters: {
			allowedAuthMethods: ['PAN_ONLY', 'CRYPTOGRAM_3DS'],
			allowedCardNetworks: ['AMEX', 'DISCOVER', 'JCB', 'MASTERCARD', 'VISA']
		}
	};

	function readConfig( pElement, pAttribute ) {
		try {
			return JSON.parse( pElement.getAttribute( pAttribute ) ) || {};
		} catch( e ) {
			return {};
		}
	}

	function applePayAvailable() {
		try {
			return !!( window.ApplePaySession && window.ApplePaySession.canMakePayments() );
		} catch( e ) {
			return false;
		}
	}

	function googlePaymentsClient( pEnvironment ) {
		if( window.google && google.payments && google.payments.api ) {
			return new google.payments.api.PaymentsClient( { environment: pEnvironment || 'TEST' } );
		}
		return null;
	}

	function googlePayAvailable( pEnvironment ) {
		var client = googlePaymentsClient( pEnvironment );
		if( !client ) {
			return Promise.resolve( false );
		}
		return client.isReadyToPay( { apiVersion: 2, apiVersionMinor: 0, allowedPaymentMethods: [GOOGLE_CARD] } ).then( function( pResponse ) {
			return !!pResponse.result;
		} ).catch( function() {
			return false;
		} );
	}

	// {{{ payment page
	function initTender( pElement ) {
		var config = readConfig( pElement, 'data-bt-tender' );
		var ownGroup = pElement.closest( '.form-group' );
		var panel = pElement.closest( '.payment-selection' ) || pElement.parentNode;
		var note = pElement.querySelector( '.bt-tender-note' );
		var radios = pElement.querySelectorAll( 'input[name="payment_wallet"]' );

		function chosen() {
			for( var i = 0; i < radios.length; i++ ) {
				if( radios[i].checked && !radios[i].disabled ) {
					return radios[i].value;
				}
			}
			return '';
		}

		// A wallet replaces the typed card: its rows are hidden and not posted.
		function sync() {
			var wallet = chosen();
			var groups = panel.querySelectorAll( '.form-group' );
			for( var i = 0; i < groups.length; i++ ) {
				if( groups[i] === ownGroup ) {
					continue;
				}
				groups[i].style.display = wallet ? 'none' : '';
				var fields = groups[i].querySelectorAll( 'input, select, textarea' );
				for( var j = 0; j < fields.length; j++ ) {
					fields[j].disabled = !!wallet;
				}
			}
			if( note ) {
				note.style.display = wallet ? '' : 'none';
			}
			var inlinePay = pElement.querySelector( '[data-bt-wallet-pay]' );
			if( inlinePay && inlinePay.btWallet ) {
				inlinePay.btWallet.select( wallet );
			}
		}

		function reveal( pWallet ) {
			var label = pElement.querySelector( 'label[data-wallet="' + pWallet + '"]' );
			if( label ) {
				label.style.display = '';
				label.querySelector( 'input' ).disabled = false;
			}
		}

		// A wallet remembered from an earlier visit may not exist on this device.
		function settle() {
			if( !chosen() ) {
				radios[0].checked = true;
			}
			sync();
		}

		for( var i = 0; i < radios.length; i++ ) {
			radios[i].addEventListener( 'change', sync );
		}

		var tenders = config.tenders || [];
		if( tenders.indexOf( 'paypal' ) !== -1 ) {
			// PayPal runs in any browser
			reveal( 'paypal' );
		}
		if( tenders.indexOf( 'venmo' ) !== -1 ) {
			// on a computer Venmo shows a code to scan with the phone; the pay button reports a browser it cannot use
			reveal( 'venmo' );
		}
		if( tenders.indexOf( 'applepay' ) !== -1 && applePayAvailable() ) {
			reveal( 'applepay' );
		}
		if( tenders.indexOf( 'googlepay' ) !== -1 ) {
			googlePayAvailable( config.googleEnvironment ).then( function( pAvailable ) {
				if( pAvailable ) {
					reveal( 'googlepay' );
				}
				settle();
			} );
		} else {
			settle();
		}
	}
	// }}}

	// {{{ pay button
	function initPay( pElement ) {
		var config = readConfig( pElement, 'data-bt-wallet-pay' );
		var messages = config.messages || {};
		var titles = config.titles || {};
		var form = pElement.closest( 'form' );
		var buttonBox = pElement.querySelector( '.bt-wallet-button' );
		var message = pElement.querySelector( '.bt-wallet-message' );
		var nonceInput = pElement.querySelector( 'input[name="payment_nonce"]' );
		var amountInput = pElement.querySelector( 'input[name="payment_wallet_amount"]' );
		var activeWallet = '';
		var boxes = {};
		var clientPromise = null;
		var submitted = false;

		function text( pKey ) {
			return ( messages[pKey] || '' ).replace( '{wallet}', titles[activeWallet] || '' );
		}

		function say( pText, pIsError ) {
			message.textContent = pText || '';
			message.className = 'help-block bt-wallet-message' + ( pIsError ? ' text-danger' : '' );
			message.setAttribute( 'role', pIsError ? 'alert' : 'status' );
		}

		function fail( pKey, pError ) {
			if( pError && window.console ) {
				console.error( 'Wallet payment', pError );
			}
			say( text( pKey ), true );
		}

		// The rest of the form (terms, order deadline, billing contact) is checked before the sheet opens.
		function formReady() {
			return typeof form.reportValidity !== 'function' || form.reportValidity();
		}

		// The amount the sheet shows: fixed by the server, or read from the form on an inline page.
		// The server charges its own figure and refuses when this one differs.
		function currentAmount() {
			if( !config.amountField ) {
				return config.amount;
			}
			var field = form.querySelector( '[name="' + config.amountField + '"]' );
			var value = field ? parseFloat( String( field.value ).replace( /[^0-9.]/g, '' ) ) : NaN;
			return value > 0 ? value.toFixed( config.decimals || 0 ) : '';
		}

		function finish( pNonce, pAmount ) {
			if( submitted ) {
				return;
			}
			submitted = true;
			nonceInput.value = pNonce;
			amountInput.value = pAmount;
			buttonBox.style.display = 'none';
			say( text( 'processing' ) );
			// a control named "submit" must not shadow the method
			HTMLFormElement.prototype.submit.call( form );
		}

		function startApplePay( pClient, pBox ) {
			if( !applePayAvailable() || !braintree.applePay ) {
				throw new Error( 'Apple Pay is not available' );
			}
			return braintree.applePay.create( { client: pClient } ).then( function( pApplePay ) {
				var button;
				if( window.customElements && customElements.get( 'apple-pay-button' ) ) {
					button = document.createElement( 'apple-pay-button' );
					button.setAttribute( 'buttonstyle', 'black' );
					button.setAttribute( 'type', 'buy' );
					button.setAttribute( 'locale', document.documentElement.lang || 'en-US' );
				} else {
					button = document.createElement( 'button' );
					button.type = 'button';
					button.className = 'bt-apple-pay-native';
					button.setAttribute( 'aria-label', 'Buy with Apple Pay' );
				}

				// ApplePaySession has to be created inside the click itself.
				button.addEventListener( 'click', function() {
					if( submitted || !formReady() ) {
						return;
					}
					var amount = currentAmount();
					if( !amount ) {
						fail( 'amount' );
						return;
					}
					var session = new ApplePaySession( 3, pApplePay.createPaymentRequest( {
						total: { label: config.displayName, amount: amount },
						currencyCode: config.currency,
						requiredBillingContactFields: ['postalAddress']
					} ) );
					session.onvalidatemerchant = function( pEvent ) {
						pApplePay.performValidation( { validationURL: pEvent.validationURL, displayName: config.displayName } ).then( function( pMerchantSession ) {
							session.completeMerchantValidation( pMerchantSession );
						} ).catch( function( pError ) {
							session.abort();
							fail( 'failed', pError );
						} );
					};
					session.onpaymentauthorized = function( pEvent ) {
						pApplePay.tokenize( { token: pEvent.payment.token } ).then( function( pPayload ) {
							session.completePayment( ApplePaySession.STATUS_SUCCESS );
							finish( pPayload.nonce, amount );
						} ).catch( function( pError ) {
							session.completePayment( ApplePaySession.STATUS_FAILURE );
							fail( 'failed', pError );
						} );
					};
					say( '' );
					session.begin();
				} );

				pBox.appendChild( button );
			} );
		}

		function startGooglePay( pClient, pBox ) {
			var paymentsClient = googlePaymentsClient( config.googleEnvironment );
			if( !paymentsClient || !braintree.googlePayment ) {
				throw new Error( 'Google Pay is not available' );
			}
			var options = { client: pClient, googlePayVersion: 2 };
			if( config.googleMerchantId ) {
				options.googleMerchantId = config.googleMerchantId;
			}
			return braintree.googlePayment.create( options ).then( function( pGooglePayment ) {
				var allowedPaymentMethods = pGooglePayment.createPaymentDataRequest().allowedPaymentMethods;
				return paymentsClient.isReadyToPay( { apiVersion: 2, apiVersionMinor: 0, allowedPaymentMethods: allowedPaymentMethods } ).then( function( pResponse ) {
					if( !pResponse.result ) {
						throw new Error( 'Google Pay is not ready on this device' );
					}
					pBox.appendChild( paymentsClient.createButton( {
						buttonType: 'buy',
						buttonColor: 'black',
						buttonSizeMode: 'fill',
						allowedPaymentMethods: allowedPaymentMethods,
						onClick: function() {
							if( submitted || !formReady() ) {
								return;
							}
							var amount = currentAmount();
							if( !amount ) {
								fail( 'amount' );
								return;
							}
							say( '' );
							paymentsClient.loadPaymentData( pGooglePayment.createPaymentDataRequest( {
								transactionInfo: {
									currencyCode: config.currency,
									countryCode: config.countryCode,
									totalPriceStatus: 'FINAL',
									totalPrice: amount
								}
							} ) ).then( function( pPaymentData ) {
								return pGooglePayment.parseResponse( pPaymentData );
							} ).then( function( pPayload ) {
								finish( pPayload.nonce, amount );
							} ).catch( function( pError ) {
								// closing the sheet is not a failure
								if( !pError || pError.statusCode !== 'CANCELED' ) {
									fail( 'failed', pError );
								}
							} );
						}
					} ) );
				} );
			} );
		}

		function startPayPal( pClient, pBox ) {
			if( !braintree.paypalCheckout ) {
				throw new Error( 'PayPal is not available' );
			}
			var intent = config.paypalIntent || 'capture';
			return braintree.paypalCheckout.create( { client: pClient } ).then( function( pPayPalCheckout ) {
				return pPayPalCheckout.loadPayPalSDK( { currency: config.currency, intent: intent } ).then( function() {
					var amount = '';
					return paypal.Buttons( {
						fundingSource: paypal.FUNDING.PAYPAL,
						style: { layout: 'horizontal', height: 48, tagline: false, label: 'pay' },
						// refusing here keeps the PayPal window from opening
						onClick: function( pData, pActions ) {
							amount = currentAmount();
							if( submitted || !formReady() ) {
								return pActions.reject();
							}
							if( !amount ) {
								fail( 'amount' );
								return pActions.reject();
							}
							say( '' );
							return pActions.resolve();
						},
						createOrder: function() {
							return pPayPalCheckout.createPayment( { flow: 'checkout', amount: amount, currency: config.currency, intent: intent } );
						},
						onApprove: function( pData ) {
							return pPayPalCheckout.tokenizePayment( pData ).then( function( pPayload ) {
								finish( pPayload.nonce, amount );
							} );
						},
						onError: function( pError ) {
							fail( 'failed', pError );
						}
					} ).render( pBox );
				} );
			} );
		}

		function startVenmo( pClient, pBox ) {
			if( !braintree.venmo ) {
				throw new Error( 'Venmo is not available' );
			}
			var options = {
				client: pClient,
				// a computer shows a code to scan with the phone
				allowDesktop: true,
				// one payment, not a stored Venmo account
				paymentMethodUsage: 'single_use',
				// the customer comes back to this page after approving in the Venmo app and the page waits
				// for the result, rather than Venmo reopening the page (it is the result of a form post)
				requireManualReturn: true
			};
			if( config.venmoProfileId ) {
				options.profileId = config.venmoProfileId;
			}
			return braintree.venmo.create( options ).then( function( pVenmo ) {
				if( !pVenmo.isBrowserSupported() ) {
					throw new Error( 'Venmo does not support this browser' );
				}
				var button = document.createElement( 'button' );
				button.type = 'button';
				button.className = 'bt-venmo-button';
				// "Pay with" followed by Venmo's own logo; the full wording stays as the accessible name
				var label = messages.venmoButton || 'Pay with Venmo';
				var parts = titles.venmo ? label.split( titles.venmo ) : [label];
				if( config.venmoLogo && parts.length === 2 ) {
					var logo = document.createElement( 'img' );
					logo.src = config.venmoLogo;
					logo.alt = '';
					button.setAttribute( 'aria-label', label );
					button.appendChild( document.createTextNode( parts[0].replace( /\s+$/, '' ) ) );
					button.appendChild( logo );
					if( parts[1] ) {
						button.appendChild( document.createTextNode( parts[1] ) );
					}
				} else {
					button.textContent = label;
				}
				button.addEventListener( 'click', function() {
					if( submitted || !formReady() ) {
						return;
					}
					var amount = currentAmount();
					if( !amount ) {
						fail( 'amount' );
						return;
					}
					button.disabled = true;
					say( text( 'venmoWaiting' ) );
					pVenmo.tokenize().then( function( pPayload ) {
						finish( pPayload.nonce, amount );
					} ).catch( function( pError ) {
						button.disabled = false;
						// closing Venmo or its code is not a failure
						if( pError && /^VENMO_(APP_|DESKTOP_)?CANCELED$/.test( pError.code || '' ) ) {
							say( '' );
						} else {
							fail( 'failed', pError );
						}
					} );
				} );
				pBox.appendChild( button );
			} );
		}

		// Draw (once) and show the button for one wallet.
		function mount( pWallet ) {
			var wallet;
			activeWallet = pWallet;
			for( wallet in boxes ) {
				boxes[wallet].style.display = ( wallet === pWallet ) ? '' : 'none';
			}
			say( '' );
			if( boxes[pWallet] ) {
				return;
			}
			var box = boxes[pWallet] = document.createElement( 'div' );
			buttonBox.appendChild( box );
			if( !window.braintree || !braintree.client ) {
				fail( 'unavailable' );
				return;
			}
			say( text( 'loading' ) );
			clientPromise = clientPromise || braintree.client.create( { authorization: config.clientToken } );
			clientPromise.then( function( pClient ) {
				if( pWallet === 'applepay' ) {
					return startApplePay( pClient, box );
				}
				if( pWallet === 'paypal' ) {
					return startPayPal( pClient, box );
				}
				return pWallet === 'venmo' ? startVenmo( pClient, box ) : startGooglePay( pClient, box );
			} ).then( function() {
				if( activeWallet === pWallet ) {
					say( '' );
				}
			} ).catch( function( pError ) {
				if( activeWallet === pWallet ) {
					fail( 'unavailable', pError );
				}
			} );
		}

		if( !form ) {
			return;
		}

		if( config.inline ) {
			// driven by the tender choice beside it
			pElement.btWallet = {
				select: function( pWallet ) {
					var i;
					var submits = config.submitSelector ? form.querySelectorAll( config.submitSelector ) : [];
					for( i = 0; i < submits.length; i++ ) {
						submits[i].style.display = pWallet ? 'none' : '';
					}
					pElement.style.display = pWallet ? '' : 'none';
					if( pWallet ) {
						mount( pWallet );
					}
				}
			};
		} else {
			mount( config.wallet );
		}
	}
	// }}}

	function init() {
		var i;
		// pay blocks first: an inline one has to exist before its tender choice drives it
		var buttons = document.querySelectorAll( '[data-bt-wallet-pay]' );
		for( i = 0; i < buttons.length; i++ ) {
			initPay( buttons[i] );
		}
		var tenders = document.querySelectorAll( '[data-bt-tender]' );
		for( i = 0; i < tenders.length; i++ ) {
			initTender( tenders[i] );
		}
	}

	if( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
})();
