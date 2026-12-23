package org.chisimba.wild;
import java.time.LocalDate;

public final class TrialTest {
    public static void main(String[] args) {
        for(String first:new String[]{"2026-12-23","2027-01-31","2028-01-31","2028-02-29"}){
            LocalDate start=LocalDate.parse(first);
            LocalDate expiry=start.plusMonths(1);
            if(Access.writable(start,start.minusDays(1),false)
                || !Access.writable(start,start,false)
                || !Access.writable(start,expiry.minusDays(1),false)
                || Access.writable(start,expiry,false)
                || !Access.writable(start,expiry.plusYears(1),true))
                throw new AssertionError(first);
        }
        System.out.println("Calendar month and lifetime checks passed.");
    }
}
