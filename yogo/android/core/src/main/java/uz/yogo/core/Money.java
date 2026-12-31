package uz.yogo.core;

/** Pul har doim butun so'mda. */
public final class Money {
    private Money() {}

    public static String som(long n) {
        String s = Long.toString(Math.abs(n));
        StringBuilder b = new StringBuilder();
        for (int i = 0; i < s.length(); i++) {
            if (i > 0 && (s.length() - i) % 3 == 0) b.append('\u00a0');
            b.append(s.charAt(i));
        }
        return (n < 0 ? "-" : "") + b + "\u00a0so'm";
    }
}
