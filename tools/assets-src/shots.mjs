// Scratch: screenshots of the plugin in a local WordPress. Usage: node shots.mjs <pptr dir> <out dir> <base url>
import { createRequire } from 'module';
const [ pptrDir, outDir, base ] = process.argv.slice( 2 );
const require = createRequire( pptrDir + '/package.json' );
const puppeteer = require( 'puppeteer-core' );

const browser = await puppeteer.launch( { executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: 'new' } );
const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

// 1. Settings page, after "Test connection".
{
	const page = await browser.newPage();
	await page.setViewport( { width: 1280, height: 900, deviceScaleFactor: 1 } );
	await page.goto( base + '/wp-admin/options-general.php?page=tempmailcheck&tmc_autologin=1', { waitUntil: 'networkidle0' } );
	if ( ! ( await page.$( '#tempmailcheck-test' ) ) ) {
		await page.goto( base + '/wp-admin/options-general.php?page=tempmailcheck', { waitUntil: 'networkidle0' } );
	}
	// Hide third-party admin notices so the screenshot shows only this plugin.
	await page.addStyleTag( { content: '.notice:not(.tempmailcheck-wrap .notice), .update-nag, #wpfooter, #wp-admin-bar-sqlite-db-integration, #wp-admin-bar-woocommerce-site-visibility-badge, #adminmenu a[href*="plugin-check"], #adminmenu a[href*="sqlite-integration"] { display: none !important; }' } );
	await page.click( '#tempmailcheck-test' );
	await page.waitForFunction( () => document.querySelector( '#tempmailcheck-test-result' ).classList.contains( 'is-success' ) || document.querySelector( '#tempmailcheck-test-result' ).classList.contains( 'is-error' ), { timeout: 15000 } );
	console.log( 'test result:', await page.$eval( '#tempmailcheck-test-result', ( e ) => e.textContent ) );
	const height = await page.evaluate( () => document.querySelector( '.tempmailcheck-privacy' ).getBoundingClientRect().bottom + window.scrollY + 24 );
	await page.screenshot( { path: outDir + '/screenshot-1.png', clip: { x: 0, y: 0, width: 1280, height: Math.ceil( height ) } } );
	await page.close();
}

// 2. Registration form refusing a disposable address (logged out).
{
	const context = await browser.createBrowserContext();
	const page = await context.newPage();
	await page.setViewport( { width: 800, height: 720, deviceScaleFactor: 1 } );
	await page.goto( base + '/wp-login.php?action=register', { waitUntil: 'networkidle0' } );
	await page.type( '#user_login', 'jane' );
	await page.type( '#user_email', 'jane@mailinator.com' );
	await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '#wp-submit' ) ] );
	console.log( 'register error:', await page.$eval( '#login_error', ( e ) => e.textContent.trim() ) );
	await page.screenshot( { path: outDir + '/screenshot-2.png' } );
	await context.close();
}

// 3. Checkout block refusing a disposable billing email (logged out).
{
	const context = await browser.createBrowserContext();
	const page = await context.newPage();
	await page.setViewport( { width: 1280, height: 1100, deviceScaleFactor: 1 } );
	await page.goto( base + '/?add-to-cart=11', { waitUntil: 'networkidle0' } );
	await page.goto( base + '/?page_id=7', { waitUntil: 'networkidle0' } );
	await page.waitForSelector( '#email', { timeout: 30000 } );
	const fill = async ( selector, value ) => {
		const el = await page.$( selector );
		if ( el ) {
			await el.click( { clickCount: 3 } );
			await el.type( value );
		}
		return !! el;
	};
	await fill( '#email', 'jane@mailinator.com' );
	console.log( 'fields:', await page.$$eval( 'input[id^="billing-"], select[id^="billing-"], input[id^="shipping-"], select[id^="shipping-"]', ( els ) => els.map( ( e ) => e.id ).join( ',' ) ) );
	for ( const prefix of [ 'billing', 'shipping' ] ) {
		await fill( `#${ prefix }-first_name`, 'Jane' );
		await fill( `#${ prefix }-last_name`, 'Doe' );
		await fill( `#${ prefix }-address_1`, '1 Main St' );
		await fill( `#${ prefix }-city`, 'San Francisco' );
		await fill( `#${ prefix }-postcode`, '94105' );
		await fill( `#${ prefix }-phone`, '5555555555' );
		const state = await page.$( `select#${ prefix }-state` );
		if ( state ) {
			await page.select( `select#${ prefix }-state`, 'CA' );
		}
	}
	await sleep( 1500 );
	await page.click( '.wc-block-components-checkout-place-order-button' );
	await page.waitForSelector( '.wc-block-components-notice-banner.is-error', { timeout: 30000 } );
	await sleep( 800 );
	console.log( 'checkout error:', await page.$eval( '.wc-block-components-notice-banner.is-error', ( e ) => e.textContent.trim() ) );
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	const box = await page.evaluate( () => {
		const main = document.querySelector( '.wp-block-woocommerce-checkout' ).getBoundingClientRect();
		return { y: Math.max( 0, main.top + window.scrollY - 140 ), h: Math.min( 1000, main.height + 180 ) };
	} );
	await page.screenshot( { path: outDir + '/screenshot-3.png', clip: { x: 0, y: box.y, width: 1280, height: box.h } } );
	await context.close();
}

await browser.close();
