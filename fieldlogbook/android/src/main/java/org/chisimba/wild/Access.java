package org.chisimba.wild;

import java.time.LocalDate;

final class Access {
    static boolean writable(LocalDate start, LocalDate today, boolean owned) {
        return owned || (!today.isBefore(start) && today.isBefore(start.plusMonths(1)));
    }
    private Access() {}
}
