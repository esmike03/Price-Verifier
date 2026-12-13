package com.priceverifier;

import org.junit.Test;
import java.io.*;
import java.nio.charset.StandardCharsets;
import java.util.List;
import static org.junit.Assert.*;

public class CatalogTest {
    private InputStream csv(String s) {
        return new ByteArrayInputStream(s.getBytes(StandardCharsets.UTF_8));
    }

    @Test public void sharedPriceFixture() throws Exception {
        try (BufferedReader r = new BufferedReader(new InputStreamReader(
                getClass().getResourceAsStream("/prices.tsv"), StandardCharsets.UTF_8))) {
            String line;
            while ((line = r.readLine()) != null) {
                String[] pair = line.split("\t");
                Long expected = "invalid".equals(pair[1]) ? null : Long.valueOf(pair[1]);
                assertEquals(pair[0], expected, ProductImporter.parsePriceCents(pair[0]));
            }
        }
    }

    @Test public void quotedCsvAndIdentifiers() throws Exception {
        ProductImporter.Batch batch = new ProductImporter().parse("catalog.csv",
                csv("\uFEFFean,description,srp\n0012,\"Milk, 1L\",\"10,50\"\n1234,Fruit,1e2\n12E+3,Fruit,2\n"));
        assertEquals(1, batch.products.size());
        assertEquals("0012", batch.products.get(0).barcode);
        assertEquals(1050, batch.products.get(0).priceCents);
        assertTrue(Product.lookupVariants("013000002127").contains("0013000002127"));
        assertTrue(Product.lookupVariants("69025310").contains("0000069025310"));
        assertTrue(Product.lookupVariants("04252614").contains("042100005264"));
    }

    @Test public void pipePositionsAndPrices() throws Exception {
        ProductImporter.Format format = new ProductImporter.Format('|', 2, new String[]{"1","4","5","6"});
        ProductImporter.Batch batch = new ProductImporter().preview(csv(
                "\uFEFF400019020192|12|492|productname|19201|PCS\r\n"
              + "000000000018|10||\"Tea | Lemon\"|0050|PACK\n"
              + "001|10|340|Bad|19.20|BOX"), format, 3);
        assertEquals(3, batch.totalRows);
        assertEquals(2, batch.products.size());
        assertEquals(19201L, batch.products.get(0).priceCents);
        assertEquals("productname", batch.products.get(0).name);
        assertEquals("000000000018", batch.products.get(1).barcode);
        assertEquals("Tea | Lemon", batch.products.get(1).name);
        assertEquals("PACK", batch.products.get(1).uom);
        assertEquals(50L, batch.products.get(1).priceCents);
        assertEquals(Long.valueOf(1920100), PriceParser.importCents("19201",0));
        assertEquals(Long.valueOf(1921), PriceParser.importCents("19205",3));
        assertNull(PriceParser.importCents("123.45",2));
        assertNull(PriceParser.importCents("-123",2));
        assertNull(PriceParser.importCents("9999999999999999999999",2));
        assertEquals(100L, new ProductImporter().preview(csv("barcode|name|price\n01|Bread|1"),
                new ProductImporter.Format('|',0,null),3).products.get(0).priceCents);
    }

    @Test(expected = IllegalArgumentException.class) public void rejectDuplicateMapping() {
        new ProductImporter.Format('|', 2, new String[]{"1","4","4"});
    }

    @Test(expected = IOException.class) public void truncatedInput() throws Exception {
        new ProductImporter().parse("catalog.csv", csv("barcode,name,price\n1,\"Milk,2"));
    }

    @Test public void saleAndGiftCanOverlap() throws Exception {
        List<Promo> p = new PromoImporter().parse(csv("barcode,type,value,buy,take,start,end\n"
                + "1,percent,25,,,2026-12-13,2026-12-13\n1,buy_take,,1,1,,\n1,fixed,8.00,,,,\n"));
        Promo.Best best = Promo.choose(p,1000L,"2026-12-13");
        assertEquals(750, best.priceCents);
        assertNotNull(best.buyTake);
        assertEquals(800, Promo.choose(p,1000L,"2026-12-14").priceCents);
    }

    @Test public void retryIsBounded() {
        assertEquals(30000L, SyncPolicy.retryDelay(0));
        assertEquals(60000L, SyncPolicy.retryDelay(1));
        assertEquals(1800000L, SyncPolicy.retryDelay(99));
    }
}
