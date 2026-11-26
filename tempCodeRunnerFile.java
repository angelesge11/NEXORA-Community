
import java.util.Scanner;

public class caligaganjiro {
    public static void main(String[] args) {

        Scanner input = new Scanner(System.in);

        // Part 1 - Input
        System.out.print("Enter Full Name: ");
        String fullName = input.nextLine();

        System.out.print("Enter Age: ");
        int age = input.nextInt();

        System.out.print("Enter Height in meters: ");
        double height = input.nextDouble();

        System.out.print("Enter GPA: ");
        double gpa = input.nextDouble();

        System.out.print("Enter First Letter of Middle Name: ");
        char middleInitial = input.next().charAt(0);

        System.out.print("Are you currently enrolled? (true/false): ");
        boolean isEnrolled = input.nextBoolean();

        // Part 2 - Output
        System.out.println("\n===== STUDENT INFORMATION =====");
        System.out.println("Full Name: " + fullName);
        System.out.println("Age: " + age);
        System.out.println("Height: " + height + " meters");
        System.out.println("GPA: " + gpa);
        System.out.println("Middle Initial: " + middleInitial);
        System.out.println("Currently Enrolled: " + isEnrolled);
        System.out.println("================================");

        input.close();
    }
}
