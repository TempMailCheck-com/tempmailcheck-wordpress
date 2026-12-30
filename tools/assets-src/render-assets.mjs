// Scratch: render icon and banner HTML to PNG. Usage: node render-assets.mjs <pptr dir> <html dir> <out dir>
import { createRequire } from 'module';
const [ pptrDir, htmlDir, outDir ] = process.argv.slice( 2 );
const require = createRequire( pptrDir + '/package.json' );
const puppeteer = require( 'puppeteer-core' );
const browser = await puppeteer.launch( { executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: 'new' } );
const jobs = [
	[ 'icon.html', 256, 256, 1, 'icon-256x256.png' ],
	[ 'icon.html', 256, 256, 0.5, 'icon-128x128.png' ],
	[ 'banner.html', 772, 250, 1, 'banner-772x250.png' ],
	[ 'banner.html', 772, 250, 2, 'banner-1544x500.png' ],
];
for ( const [ file, w, h, dpr, out ] of jobs ) {
	const page = await browser.newPage();
	await page.setViewport( { width: w, height: h, deviceScaleFactor: dpr } );
	await page.goto( 'file://' + htmlDir + '/' + file, { waitUntil: 'load' } );
	await page.screenshot( { path: outDir + '/' + out, clip: { x: 0, y: 0, width: w, height: h } } );
	await page.close();
}
await browser.close();
