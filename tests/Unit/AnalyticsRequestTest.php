<?php
declare(strict_types=1);

use Magento\Checkout\Model\Session;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Event\Observer;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Controller\Analytics\Track;
use ThirdParty\BlogArticle\Model\Analytics\{Attribution, Consent, Counters};
use ThirdParty\BlogArticle\Model\Catalog\StorefrontProducts;
use ThirdParty\BlogArticle\Model\{Post, PostFactory, PostProductLink, PostVisibility, PreviewToken};
use ThirdParty\BlogArticle\Observer\Analytics\{CartAdded, OrderSuccess};

final class AnalyticsRequestTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testControllerAndCheckoutObserversShareOnlyConsentedAndEligibleTouches(): void
    {
        require __DIR__ . '/../stubs/AnalyticsStubs.php';
        $session = new Session(['quote_id' => 5]);
        $consent = $this->createMock(Consent::class);
        $granted = true;
        $consent->method('enabled')->willReturn(true);
        $consent->method('allowed')->willReturnCallback(static function () use (&$granted) {
            return $granted;
        });
        $stores = new class implements StoreManagerInterface {
            public function getStore() { return new Post(['id' => 7]); }
        };
        $posts = $this->createMock(PostFactory::class);
        $posts->method('create')->willReturn(new class extends Post {
            public function load($id)
            {
                return $this->setData([
                    'id' => $id, 'is_active' => $id === 2 ? 0 : 1, 'store_id' => $id === 3 ? 8 : 7,
                    'published_at' => $id === 4 ? '2099-01-01 00:00:00' : null,
                ]);
            }
        });
        $links = $this->createMock(PostProductLink::class);
        $links->method('getProductIdsForPost')->willReturn([101, 102]);
        $products = $this->createMock(StorefrontProducts::class);
        $products->method('load')->willReturn([101 => new stdClass()]);
        $totals = [];
        $counters = $this->createMock(Counters::class);
        $counters->method('increment')->willReturnCallback(
            static function ($store, $post, $product, $changes) use (&$totals) {
                unset($changes['event_day']);
                $totals[] = [$store, $post, $product, $changes];
            }
        );
        $service = new Attribution(
            $consent,
            $session,
            $stores,
            new PostVisibility($this->createMock(PreviewToken::class), $stores),
            $posts,
            $links,
            $products,
            $counters
        );
        $request = new class implements RequestInterface {
            public array $params = [];
            public function getParam($key, $defaultValue = null) { return $this->params[$key] ?? $defaultValue; }
        };
        $controller = new Track($request, new RawFactory(), new Validator(), $service);
        self::assertSame(403, $controller->execute()->status);
        $base = ['post_id' => 1, 'product_id' => 101, 'event' => 'click', 'form_key' => 'valid'];
        foreach ([['event' => 'order'], ['event' => 'cart'], ['preview' => 'signed'], ['post_id' => [1]]] as $invalid) {
            $request->params = $invalid + $base;
            self::assertSame(400, $controller->execute()->status);
        }
        foreach ([['post_id' => 2], ['post_id' => 3], ['post_id' => 4], ['product_id' => 102], ['product_id' => 103]] as $hidden) {
            $request->params = $hidden + $base;
            self::assertSame(204, $controller->execute()->status);
        }
        self::assertSame([], $totals);
        $request->params = $base;
        self::assertSame(204, $controller->execute()->status);
        $cart = new CartAdded($service);
        $event = new Observer(['request' => $request, 'product' => new Post(['id' => 101])]);
        $observer = new Observer(['event' => $event]);
        $cart->execute($observer);
        $cart->execute($observer);
        $success = new OrderSuccess($service);
        $order = new class(['id' => 999, 'store_id' => 7, 'quote_id' => 6]) extends Post {
            public function isCanceled() { return false; }
            public function getAllVisibleItems() { return [new Post(['product_id' => 101])]; }
        };
        $event->setOrder($order);
        $success->execute($observer);
        self::assertCount(2, $totals);
        $order->setQuoteId(5);
        $success->execute($observer);
        $success->execute($observer);
        self::assertSame([
            [7, 1, 101, ['impressions' => 1, 'clicks' => 1]],
            [7, 1, 101, ['carts' => 1]],
            [7, 1, 101, ['orders' => 1]],
        ], $totals);
        $granted = false;
        $request->params['blog_post_id'] = 8;
        $cart->execute($observer);
        self::assertNull($session->getData('blog_article_touches'));
        self::assertCount(3, $totals);
        $granted = true;
        $cart->execute($observer);
        self::assertSame([7, 8, 101, ['impressions' => 1, 'carts' => 1]], $totals[3]);
    }
}
